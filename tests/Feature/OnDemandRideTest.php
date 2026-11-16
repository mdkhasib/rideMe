<?php

use App\Models\DriverPresence;
use App\Models\RideOffer;
use App\Models\RidePricing;
use App\Models\RideRequest;
use App\Models\VehicleCategory;
use App\Services\RideDispatchService;
use Illuminate\Validation\ValidationException;

it('quotes every vehicle type with the minimum fare, distance and surge the admin set', function () {
    $rider = passenger();
    $pickup = ['pickup_lat' => 23.7806, 'pickup_lng' => 90.4167, 'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066];

    $quotes = api($rider)->postJson('/api/v1/rides/estimate', $pickup)->assertOk()->assertJsonCount(2, 'data')->json('data');
    expect(collect($quotes)->firstWhere('category', 'bike')['fare'])->toBe(expectedFare('bike'))
        ->and(collect($quotes)->firstWhere('category', 'car')['fare'])->toBe(expectedFare('car'));

    // The admin turns on 1.5x surge for bikes.
    RidePricing::where('vehicle_category_id', VehicleCategory::where('slug', 'bike')->value('id'))->update(['surge_multiplier' => 1.5]);
    expect(collect(api($rider)->postJson('/api/v1/rides/estimate', $pickup)->json('data'))->firstWhere('category', 'bike')['fare'])->toBe(expectedFare('bike', 1.5));

    // A very short hop still pays the minimum; a very long one is refused.
    $short = api($rider)->postJson('/api/v1/rides/estimate', ['dropoff_lat' => 23.7840, 'dropoff_lng' => 90.4167] + $pickup)->assertOk();
    expect(collect($short->json('data'))->firstWhere('category', 'bike')['fare'])->toBeGreaterThanOrEqual(5000);
    api($rider)->postJson('/api/v1/rides/estimate', ['dropoff_lat' => 22.3590, 'dropoff_lng' => 91.8210] + $pickup)->assertStatus(422)->assertJsonValidationErrors('dropoff');
    api($rider)->postJson('/api/v1/rides/estimate', ['dropoff_lat' => 23.7806, 'dropoff_lng' => 90.4167] + $pickup)->assertStatus(422);
    api($rider)->postJson('/api/v1/rides/estimate', ['pickup_lat' => 48.8, 'pickup_lng' => 2.3] + $pickup)->assertStatus(422);
});

it('offers a ride only to nearby free drivers with the right vehicle', function () {
    $near = onlineDriver('bike', 23.7810, 90.4170);
    onlineDriver('bike', 23.8069, 90.3687);                     // about 5 km+ away: outside the search radius
    onlineDriver('car', 23.7810, 90.4170);                      // wrong vehicle type
    $stale = onlineDriver('bike', 23.7811, 90.4171);
    DriverPresence::where('user_id', $stale->id)->update(['last_seen_at' => now()->subMinutes(5)]);
    $offline = onlineDriver('bike', 23.7812, 90.4172);
    app(RideDispatchService::class)->goOffline($offline);

    $rider = passenger(50000);
    $response = api($rider)->postJson('/api/v1/rides', rideBody())->assertCreated()
        ->assertJsonPath('data.status', 'searching')->assertJsonPath('data.fare.estimate', expectedFare())
        ->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.driver', null);

    expect(RideOffer::pluck('driver_id')->all())->toBe([$near->id])
        ->and(balance($rider))->toBe(50000 - expectedFare())
        ->and($response->json('data.start_code'))->toBeNull();

    api($near)->getJson('/api/v1/driver/ride-state')->assertOk()->assertJsonCount(1, 'data.offers')
        ->assertJsonPath('data.offers.0.pickup.label', 'Gulshan 1 Circle')->assertJsonPath('data.offers.0.fare', expectedFare());
    api($near)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'ride.offer']);
});

it('gives the ride to the first driver who accepts and tells the others it is gone', function () {
    $first = onlineDriver('bike', 23.7810, 90.4170);
    $second = onlineDriver('bike', 23.7820, 90.4180);
    $rider = passenger(50000);

    $id = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');
    $offers = RideOffer::where('ride_request_id', $id)->get()->keyBy('driver_id');
    expect($offers)->toHaveCount(2);

    api($first)->postJson("/api/v1/driver/offers/{$offers[$first->id]->id}/accept")->assertOk()
        ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.driver.id', $first->id)->assertJsonPath('data.start_code', null);
    api($second)->postJson("/api/v1/driver/offers/{$offers[$second->id]->id}/accept")->assertStatus(422)->assertJsonValidationErrors('offer');
    api($first)->postJson("/api/v1/driver/offers/{$offers[$first->id]->id}/accept")->assertStatus(422);

    expect($offers[$second->id]->fresh()->status)->toBe('taken');
    api($second)->getJson('/api/v1/driver/ride-state')->assertJsonCount(0, 'data.offers');

    // Only the passenger sees the start code, and the driver's contact and position while the ride is live.
    api($rider)->getJson("/api/v1/rides/{$id}")->assertOk()->assertJsonPath('data.driver.phone', $first->phone)
        ->assertJsonPath('data.driver.location.lat', 23.781)->assertJsonPath('data.start_code', RideRequest::find($id)->start_code);
    api($first)->getJson("/api/v1/rides/{$id}")->assertJsonPath('data.start_code', null)->assertJsonPath('data.passenger.phone', $rider->phone);
    api(passenger())->getJson("/api/v1/rides/{$id}")->assertForbidden();
    api($rider)->getJson('/api/v1/rides/current')->assertOk()->assertJsonPath('data.id', $id);
    api($rider)->postJson('/api/v1/rides', rideBody())->assertStatus(422)->assertJsonValidationErrors('ride');
});

it('runs a wallet ride from accept to payout and lets both sides rate it', function () {
    $driver = onlineDriver();
    $rider = passenger(50000);
    $ride = acceptedRide($rider, $driver);
    $fare = expectedFare();

    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/start", ['code' => $ride->start_code])->assertStatus(422);  // not arrived yet
    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/arrive")->assertOk()->assertJsonPath('data.status', 'arrived');
    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'ride.arrived']);

    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/start", ['code' => $ride->start_code === '0000' ? '1111' : '0000'])->assertStatus(422)->assertJsonValidationErrors('code');
    api(passenger())->postJson("/api/v1/driver/rides/{$ride->id}/start", ['code' => $ride->start_code])->assertForbidden();   // not a driver
    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/start", ['code' => $ride->start_code])->assertOk()->assertJsonPath('data.status', 'in_progress');
    api($rider)->postJson("/api/v1/rides/{$ride->id}/cancel")->assertStatus(422);                                             // too late to cancel

    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/complete")->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.fare.final', $fare);

    $commission = (int) round($fare * 12 / 100);
    expect(balance($driver))->toBe($fare - $commission)->and($ride->fresh()->commission)->toBe($commission)
        ->and(balance($rider))->toBe(50000 - $fare);
    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/complete")->assertStatus(422);

    api($rider)->postJson("/api/v1/rides/{$ride->id}/rating", ['stars' => 5])->assertCreated();
    api($rider)->postJson("/api/v1/rides/{$ride->id}/rating", ['stars' => 1])->assertStatus(422);
    api($driver)->postJson("/api/v1/rides/{$ride->id}/rating", ['stars' => 4])->assertCreated();
    expect((float) $driver->fresh()->rating_avg)->toBe(5.0)->and((float) $rider->fresh()->rating_avg)->toBe(4.0);

    api($rider)->getJson('/api/v1/rides')->assertOk()->assertJsonCount(1, 'data');
    api($driver)->getJson('/api/v1/driver/rides')->assertOk()->assertJsonCount(1, 'data');
});

it('settles a cash ride by charging the driver the commission', function () {
    $driver = onlineDriver();
    $rider = passenger();
    $ride = acceptedRide($rider, $driver, ['payment_method' => 'cash']);

    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/arrive");
    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/start", ['code' => $ride->start_code]);
    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/complete")->assertOk();

    expect(balance($driver))->toBe(-(int) round(expectedFare() * 12 / 100))->and(balance($rider))->toBe(0)
        ->and($ride->fresh()->payment_status)->toBe('paid');

    config(['rideme.booking.cash_allowed' => false]);
    api(passenger())->postJson('/api/v1/rides', rideBody(['payment_method' => 'cash']))->assertStatus(422)->assertJsonValidationErrors('payment_method');
});

it('will not take a wallet ride the passenger cannot pay for', function () {
    onlineDriver();
    $rider = passenger(100);

    api($rider)->postJson('/api/v1/rides', rideBody())->assertStatus(422)->assertJsonValidationErrors('wallet');

    expect(RideRequest::count())->toBe(0)->and(balance($rider))->toBe(100);
});

it('refunds a ride cancelled while searching, and charges a fee only once the driver has waited', function () {
    $driver = onlineDriver();
    $rider = passenger(50000);
    $fare = expectedFare();

    // While searching: free.
    $searching = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');
    api($rider)->postJson("/api/v1/rides/{$searching}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(balance($rider))->toBe(50000)->and(RideOffer::where('ride_request_id', $searching)->first()->status)->toBe('taken');
    api($driver)->getJson('/api/v1/driver/ride-state')->assertJsonCount(0, 'data.offers');

    // Soon after a driver accepts: still free.
    $ride = acceptedRide($rider, $driver);
    api($rider)->postJson("/api/v1/rides/{$ride->id}/cancel")->assertOk()->assertJsonPath('data.cancellation.fee', 0);
    expect(balance($rider))->toBe(50000)->and(balance($driver))->toBe(0);

    // After the grace period: the driver keeps the cancellation fee.
    $late = acceptedRide($rider, $driver);
    $this->travel(3)->minutes();
    api($driver)->postJson('/api/v1/driver/location', ['lat' => 23.7810, 'lng' => 90.4170]);
    api($rider)->postJson("/api/v1/rides/{$late->id}/cancel")->assertOk()->assertJsonPath('data.cancellation.fee', 2000)->assertJsonPath('data.payment.refunded', $fare - 2000);
    expect(balance($rider))->toBe(50000 - 2000)->and(balance($driver))->toBe(2000);

    api($rider)->postJson("/api/v1/rides/{$late->id}/cancel")->assertStatus(422);
});

it('charges the fee for a cash ride to the wallet and blocks new rides until it is settled', function () {
    $driver = onlineDriver();
    $rider = passenger();
    $ride = acceptedRide($rider, $driver, ['payment_method' => 'cash']);

    api($driver)->postJson("/api/v1/driver/rides/{$ride->id}/arrive");
    api($rider)->postJson("/api/v1/rides/{$ride->id}/cancel")->assertOk()->assertJsonPath('data.cancellation.fee', 2000);

    expect(balance($rider))->toBe(-2000)->and(balance($driver))->toBe(2000);
    api($rider)->postJson('/api/v1/rides', rideBody(['payment_method' => 'cash']))->assertStatus(422)->assertJsonValidationErrors('payment_method');

    fund($rider, 5000);
    api($rider)->postJson('/api/v1/rides', rideBody(['payment_method' => 'cash']))->assertCreated();
});

it('sends the ride back to the search when the driver cancels, without charging the passenger', function () {
    $first = onlineDriver('bike', 23.7810, 90.4170);
    $second = onlineDriver('bike', 23.7830, 90.4190);
    $rider = passenger(50000);
    $ride = acceptedRide($rider, $first);
    expect(RideOffer::where('driver_id', $second->id)->first()->status)->toBe('taken');

    api($first)->postJson("/api/v1/driver/rides/{$ride->id}/cancel")->assertStatus(422)->assertJsonValidationErrors('reason');
    api($first)->postJson("/api/v1/driver/rides/{$ride->id}/cancel", ['reason' => 'Flat tyre'])->assertOk()->assertJsonPath('data.ride', null);

    $ride->refresh();
    expect($ride->status)->toBe('searching')->and($ride->driver_id)->toBeNull()
        ->and(balance($rider))->toBe(50000 - expectedFare())
        ->and($first->driverProfile->fresh()->cancellations)->toBe(1)
        ->and(RideOffer::where('ride_request_id', $ride->id)->where('driver_id', $first->id)->first()->status)->toBe('cancelled');

    // The cancelling driver is not asked again; the other driver is.
    $offers = RideOffer::where('ride_request_id', $ride->id)->get()->keyBy('driver_id');
    expect($offers[$second->id]->status)->toBe('pending');
    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'ride.driver_cancelled']);
});

it('moves on to the next nearest driver when one declines', function () {
    config(['rideme.ride.offers_per_round' => 1]);
    $near = onlineDriver('bike', 23.7808, 90.4168);
    $farther = onlineDriver('bike', 23.7900, 90.4250);
    $rider = passenger(50000);

    $id = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');
    expect(RideOffer::where('ride_request_id', $id)->pluck('driver_id')->all())->toBe([$near->id]);

    $offer = RideOffer::where('driver_id', $near->id)->first();
    api($near)->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertOk()->assertJsonCount(0, 'data.offers');

    expect(RideOffer::where('ride_request_id', $id)->where('driver_id', $farther->id)->first()->status)->toBe('pending');
    api($near)->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertStatus(422);
});

it('refunds and gives up when nobody takes the ride in time, even without the scheduler', function () {
    $rider = passenger(50000);
    $id = api($rider)->postJson('/api/v1/rides', rideBody())->assertCreated()->json('data.id');
    expect(balance($rider))->toBe(50000 - expectedFare());

    // Just polling the ride after the search time is enough.
    $this->travel(3)->minutes();
    api($rider)->getJson("/api/v1/rides/{$id}")->assertOk()->assertJsonPath('data.status', 'no_driver')->assertJsonPath('data.payment.refunded', expectedFare());
    expect(balance($rider))->toBe(50000);
    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'ride.no_driver']);
});

it('lapses unanswered offers on the schedule', function () {
    $driver = onlineDriver();
    $rider = passenger(50000);
    $id = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');

    $this->travel(31)->seconds();
    DriverPresence::query()->update(['last_seen_at' => now()]);
    $this->artisan('rideme:expire-rides')->assertSuccessful();

    expect(RideOffer::where('driver_id', $driver->id)->first()->status)->toBe('expired')->and(RideRequest::find($id)->status)->toBe('searching');
    api($driver)->postJson('/api/v1/driver/offers/'.RideOffer::first()->id.'/accept')->assertStatus(422);

    $this->travel(2)->minutes();
    $this->artisan('rideme:expire-rides')->assertSuccessful();
    expect(RideRequest::find($id)->status)->toBe('no_driver');
});

it('keeps drivers and vehicles honest about who can take rides', function () {
    $rides = app(RideDispatchService::class);
    [$biker, $bike] = driver('biker', 'bike');
    [$hired] = driver('hired');
    [$owner, $cycle] = driver('professional', 'cycle');
    $unverified = passenger();

    expect(fn () => $rides->goOnline($hired, $bike->id, 23.78, 90.41))->toThrow(ValidationException::class);        // hired drivers drive for a fleet
    expect(fn () => $rides->goOnline($unverified, $bike->id, 23.78, 90.41))->toThrow(ValidationException::class);    // not verified
    expect(fn () => $rides->goOnline($owner, $cycle->id, 23.78, 90.41))->toThrow(ValidationException::class);        // no price list for cycles
    expect(fn () => $rides->goOnline($biker, vehicle(passenger(), 'bike')->id, 23.78, 90.41))->toThrow(ValidationException::class); // someone else's vehicle

    api($biker)->postJson('/api/v1/driver/online', ['vehicle_id' => $bike->id, 'lat' => 23.78, 'lng' => 90.41])->assertOk()->assertJsonPath('data.online', true)->assertJsonPath('data.vehicle.id', $bike->id);
    api($biker)->postJson('/api/v1/driver/location', ['lat' => 23.79, 'lng' => 90.42])->assertOk()->assertJsonPath('data.location.lat', 23.79);
    api($biker)->postJson('/api/v1/driver/online', ['vehicle_id' => $bike->id, 'lat' => 12, 'lng' => 90.41])->assertStatus(422);
    api($hired)->postJson('/api/v1/driver/online', ['vehicle_id' => $bike->id, 'lat' => 23.78, 'lng' => 90.41])->assertForbidden();
    api(passenger())->getJson('/api/v1/driver/ride-state')->assertForbidden();

    // A driver in the middle of a ride cannot go offline, and a driver's own ride is never offered to themselves.
    $ride = acceptedRide(passenger(50000), onlineDriver());
    expect(fn () => $rides->goOffline($ride->driver))->toThrow(ValidationException::class);

    api($biker)->postJson('/api/v1/driver/offline')->assertOk()->assertJsonPath('data.online', false);
});

it('lets staff cancel a ride with a refund and put a driver on a waiting ride', function () {
    $rider = passenger(50000);
    $id = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');
    $ride = RideRequest::find($id);
    $late = onlineDriver('bike', 23.7900, 90.4250);

    app(RideDispatchService::class)->assign($ride, $late, null);
    expect($ride->fresh())->status->toBe('accepted')->driver_id->toBe($late->id);

    app(RideDispatchService::class)->cancelByAdmin($ride, null, 'Rider asked support');
    expect($ride->fresh())->status->toBe('cancelled')->cancelled_by->toBe('admin')
        ->and(balance($rider))->toBe(50000);
    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['title' => 'Ride cancelled by RideMe']);

    expect(fn () => app(RideDispatchService::class)->cancelByAdmin($ride->fresh(), null, 'again'))->toThrow(ValidationException::class);
});
