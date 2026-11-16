<?php

use App\Jobs\SendSms;
use App\Models\Booking;
use App\Models\SosAlert;
use App\Services\BookingService;
use App\Services\TripService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/** Book the plan's trip today for a passenger and return the Booking. */
function book($user, $plan, array $extra = [], ?string $date = null): Booking
{
    [$from, , $to] = stopIds($plan) + [null, null, null];
    $stops = stopIds($plan);

    $id = api($user)->postJson('/api/v1/trips/'.tripOf($plan, $date)->id.'/bookings', $extra + ['from_stop_id' => $stops[0], 'to_stop_id' => end($stops)])
        ->assertCreated()->json('data.id');

    return Booking::find($id);
}

it('books a seat from the wallet and confirms the trip', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(50000);
    $stops = stopIds($plan);

    $response = api($rider)->postJson('/api/v1/trips/'.tripOf($plan)->id.'/bookings', ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.fare_total', 10000)
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.driver.phone', $driver->phone);

    expect($response->json('data.boarding_code'))->toMatch('/^\d{4}$/')
        ->and(balance($rider))->toBe(40000)
        ->and(tripOf($plan)->seats_booked)->toBe(1)
        ->and(tripOf($plan)->status)->toBe('confirmed')
        ->and(Booking::first()->commission)->toBe(1000);

    api($rider)->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data');
    api(passenger())->getJson('/api/v1/bookings/'.$response->json('data.id'))->assertStatus(403);
    api($rider)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.type', 'booking.confirmed');
});

it('refuses a booking the wallet cannot pay for and keeps the seat free', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $stops = stopIds($plan);

    api(passenger(5000))->postJson('/api/v1/trips/'.tripOf($plan)->id.'/bookings', ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])
        ->assertStatus(422)->assertJsonValidationErrors('wallet');

    expect(Booking::count())->toBe(0)->and(tripOf($plan)->seats_booked)->toBe(0);
});

it('never sells more seats than the vehicle has', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car); // 3 seats
    $stops = stopIds($plan);

    book(passenger(50000), $plan, ['seats' => 2]);
    api(passenger(50000))->postJson('/api/v1/trips/'.tripOf($plan)->id.'/bookings', ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2], 'seats' => 2])
        ->assertStatus(422)->assertJsonValidationErrors('seats');
    book(passenger(50000), $plan);

    expect(tripOf($plan)->seats_booked)->toBe(3)->and(tripOf($plan)->seatsLeft())->toBe(0);

    // A full trip no longer shows in search.
    api(passenger())->getJson('/api/v1/search/trips?'.http_build_query([
        'date' => '2026-11-16', 'from_area_id' => point('Bashundhara Gate')->area_id, 'to_area_id' => point('Gulshan 1 Circle')->area_id,
    ]))->assertJsonCount(0, 'data');
});

it('charges less for part of the route and allows cash when enabled', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $stops = stopIds($plan);
    $rider = passenger();

    $response = api($rider)->postJson('/api/v1/trips/'.tripOf($plan)->id.'/bookings', [
        'from_stop_id' => $stops[1], 'to_stop_id' => $stops[2], 'payment_method' => 'cash',
    ])->assertCreated()->assertJsonPath('data.payment_status', 'due');

    expect($response->json('data.fare_total'))->toBeGreaterThan(3000)->toBeLessThan(5000);

    config(['rideme.booking.cash_allowed' => false]);
    api(passenger())->postJson('/api/v1/trips/'.tripOf($plan)->id.'/bookings', [
        'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2], 'payment_method' => 'cash',
    ])->assertStatus(422)->assertJsonValidationErrors('payment_method');
});

it('rejects bookings that break the rules', function () {
    [$driver, $car] = driver(attributes: ['gender' => 'female']);
    $plan = plan($driver, $car, ['women_only' => true]);
    $trip = tripOf($plan);
    $stops = stopIds($plan);
    $payload = ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]];

    api(passenger(50000, ['gender' => 'male']))->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertStatus(422);          // women only
    api(fund($driver, 50000))->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertStatus(422);                          // own trip
    $woman = passenger(50000, ['gender' => 'female']);
    api($woman)->postJson("/api/v1/trips/{$trip->id}/bookings", ['from_stop_id' => $stops[2], 'to_stop_id' => $stops[0]])->assertStatus(422); // backwards
    api($woman)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertCreated();
    api($woman)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertStatus(422);                                         // twice

    $this->travelTo('2026-11-16 09:05:00');
    api(passenger(50000, ['gender' => 'female']))->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertStatus(422);       // departed
});

it('refunds in full when cancelled early and nothing when cancelled late', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $early = passenger(10000);
    $late = passenger(10000);
    $earlyBooking = book($early, $plan);
    $lateBooking = book($late, $plan);

    api($early)->postJson("/api/v1/bookings/{$earlyBooking->id}/cancel")->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.refunded_amount', 10000)->assertJsonPath('data.boarding_code', null);
    expect(balance($early))->toBe(10000)->and(tripOf($plan)->seats_booked)->toBe(1);

    $this->travelTo('2026-11-16 08:00:00'); // one hour before
    api($late)->postJson("/api/v1/bookings/{$lateBooking->id}/cancel")->assertOk()->assertJsonPath('data.refunded_amount', 0);
    expect(balance($late))->toBe(0)->and(tripOf($plan)->seats_booked)->toBe(0);

    api($late)->postJson("/api/v1/bookings/{$lateBooking->id}/cancel")->assertStatus(422);
    api($early)->postJson("/api/v1/bookings/{$lateBooking->id}/cancel")->assertStatus(403);
});

it('confirms a trip only when the minimum seats are booked, and refunds otherwise', function () {
    [$driver, $car] = driver();
    $filled = plan($driver, $car, ['min_seats_to_confirm' => 2]);
    [$other, $otherCar] = driver();
    $thin = plan($other, $otherCar, ['min_seats_to_confirm' => 2]);

    $lonely = passenger(10000);
    book($lonely, $thin);
    book(passenger(10000), $filled);
    expect(tripOf($filled)->status)->toBe('scheduled');
    book(passenger(10000), $filled);
    expect(tripOf($filled)->status)->toBe('confirmed');

    // Still more than 12 hours before tomorrow's trips; today's 09:00 trips are inside the cut-off.
    $this->artisan('rideme:enforce-minimum-seats')->assertSuccessful();

    expect(tripOf($thin)->status)->toBe('cancelled')
        ->and(balance($lonely))->toBe(10000)
        ->and(Booking::where('user_id', $lonely->id)->first()->cancelled_by)->toBe('system')
        ->and(tripOf($filled)->status)->toBe('confirmed')
        ->and(tripOf($thin, '2026-11-18')->status)->toBe('scheduled');
});

it('runs a whole trip: start, pick up, board with the code, no-show, finish and settle', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $trip = tripOf($plan);
    $stops = stopIds($plan);

    $walletRider = passenger(10000);
    $absent = passenger(10000);
    $cashRider = passenger();
    $paid = book($walletRider, $plan);
    $missing = book($absent, $plan);
    $cash = book($cashRider, $plan, ['payment_method' => 'cash']);

    // Too early, and not somebody else's trip.
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/start")->assertStatus(422);
    [$stranger] = driver();
    $this->travelTo('2026-11-16 08:45:00');
    api($stranger)->postJson("/api/v1/driver/trips/{$trip->id}/start")->assertStatus(403);

    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');

    // The manifest shows who to pick up where, with cash to collect, but no boarding codes.
    $manifest = api($driver)->getJson("/api/v1/driver/trips/{$trip->id}")->assertOk()
        ->assertJsonCount(3, 'data.stops.0.pickups')->assertJsonPath('data.stops.0.pickups.2.pay_cash', 10000);
    expect(json_encode($manifest->json()))->not->toContain($paid->boarding_code.'"');

    // No-show needs an arrival and the waiting time.
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$missing->id}/no-show")->assertStatus(422);
    $this->travelTo('2026-11-16 09:00:00');
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stops[0]}/arrive")->assertOk();
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$missing->id}/no-show")->assertStatus(422);

    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$paid->id}/board", ['code' => '99999'])->assertStatus(422);
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$paid->id}/board", ['code' => $paid->boarding_code])->assertOk()->assertJsonPath('data.status', 'boarded');
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$cash->id}/board", ['code' => $cash->ticket_code])->assertOk();

    $this->travelTo('2026-11-16 09:03:00');
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$missing->id}/no-show")->assertOk()->assertJsonPath('data.status', 'no_show');

    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/location", ['lat' => 23.80, 'lng' => 90.42])->assertNoContent();
    api($walletRider)->getJson("/api/v1/trips/{$trip->id}/track")->assertOk()->assertJsonPath('data.location.lat', 23.8);
    api(passenger())->getJson("/api/v1/trips/{$trip->id}/track")->assertStatus(403);

    $this->travelTo('2026-11-16 09:35:00');
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/complete")->assertOk()
        ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.arrived_on_time', true);

    // Wallet fare 100 - 10 commission, the no-show still pays 90, and 10 commission is owed on the cash fare.
    expect(balance($driver))->toBe(9000 + 9000 - 1000)
        ->and($paid->fresh()->status)->toBe('completed')
        ->and($missing->fresh()->status)->toBe('no_show')
        ->and($cash->fresh()->payment_status)->toBe('paid')
        ->and(balance($absent))->toBe(0)
        ->and($driver->driverProfile->fresh()->punctuality_score)->toBe(100.0);

    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/complete")->assertStatus(422);
});

it('lowers the punctuality score when a trip arrives late', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    book(passenger(10000), $plan);
    $service = app(TripService::class);

    $this->travelTo('2026-11-16 08:50:00');
    $service->start(tripOf($plan));
    $this->travelTo('2026-11-16 10:30:00'); // due by 09:45
    $service->complete(tripOf($plan));

    expect(tripOf($plan)->arrived_on_time)->toBeFalse()
        ->and($driver->driverProfile->fresh()->punctuality_score)->toBe(0.0);
});

it('refunds everyone and counts it against the driver when the driver cancels', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $trip = tripOf($plan);
    $rider = passenger(10000);
    $booking = book($rider, $plan);
    $this->travelTo('2026-11-16 08:30:00'); // too late for a passenger refund, but this is the driver's doing

    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/cancel")->assertStatus(422); // reason required
    api($driver)->postJson("/api/v1/driver/trips/{$trip->id}/cancel", ['reason' => 'Car broke down'])->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(balance($rider))->toBe(10000)
        ->and($booking->fresh()->cancelled_by)->toBe('driver')
        ->and($driver->driverProfile->fresh()->cancellations)->toBe(1);

    api($rider)->getJson('/api/v1/notifications')->assertJsonPath('data.0.type', 'trip.cancelled');
});

it('lets a passenger share a live trip link and press the emergency button', function () {
    Queue::fake();
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(10000, ['emergency_contact_phone' => '+8801811111111', 'name' => 'Ayesha']);
    $booking = book($rider, $plan);

    $url = api($rider)->postJson("/api/v1/bookings/{$booking->id}/share")->assertOk()->json('data.url');
    api(passenger())->postJson("/api/v1/bookings/{$booking->id}/share")->assertStatus(403);

    $this->app['auth']->forgetGuards();
    $shared = $this->getJson(parse_url($url, PHP_URL_PATH))->assertOk()
        ->assertJsonPath('data.passenger', 'Ayesha')->assertJsonPath('data.vehicle.plate', $car->plate);
    expect(json_encode($shared->json()))->not->toContain($driver->phone);
    $this->getJson('/api/v1/track/not-a-real-token')->assertStatus(404);

    api($rider)->postJson('/api/v1/sos', ['trip_id' => tripOf($plan)->id, 'lat' => 23.79, 'lng' => 90.41])->assertCreated();
    expect(SosAlert::sole()->status)->toBe('open');
    Queue::assertPushed(SendSms::class, fn (SendSms $job) => $job->phone === '+8801811111111' && str_contains($job->message, 'maps.google.com'));
});

it('takes two-way ratings after a completed ride, once each', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(10000);
    $booking = book($rider, $plan);

    api($rider)->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 5])->assertStatus(422); // not finished

    $this->travelTo('2026-11-16 08:50:00');
    $service = app(TripService::class);
    $service->start(tripOf($plan));
    $service->board(tripOf($plan), $booking, $booking->boarding_code);
    $service->complete(tripOf($plan));

    api($rider)->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 4, 'comment' => 'On time'])->assertCreated();
    api($rider)->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 1])->assertStatus(422);
    api($driver)->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 5])->assertCreated();
    api(passenger())->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 5])->assertStatus(403);
    api($rider)->postJson("/api/v1/bookings/{$booking->id}/rating", ['stars' => 9])->assertStatus(422);

    expect((float) $driver->fresh()->rating_avg)->toBe(4.0)->and($driver->fresh()->rating_count)->toBe(1)
        ->and((float) $rider->fresh()->rating_avg)->toBe(5.0);

    api($rider)->postJson('/api/v1/reports', ['subject' => 'booking', 'subject_id' => $booking->id, 'reason' => 'Rude driver'])->assertCreated();
});

it('shows a fleet owner the day\'s operations and earnings while the hired driver sees no money', function () {
    $owner = fleetOwner();
    [$hired] = driver('hired');
    $car = vehicle($owner, 'car', $owner->fleet);
    $owner->fleet->drivers()->create(['user_id' => $hired->id]);
    $plan = plan($owner, $car, ['driver_user_id' => $hired->id]);
    $trip = tripOf($plan);
    $booking = book(passenger(10000), $plan);

    $this->travelTo('2026-11-16 08:50:00');
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/start")->assertOk();
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/location", ['lat' => 23.81, 'lng' => 90.42])->assertNoContent();
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$booking->id}/board", ['code' => $booking->boarding_code])->assertOk();

    api($owner)->getJson('/api/v1/fleet/operations')->assertOk()
        ->assertJsonPath('data.0.status', 'in_progress')->assertJsonPath('data.0.seats_booked', 1)
        ->assertJsonPath('data.0.driver.id', $hired->id)->assertJsonPath('data.0.last_location.lat', 23.81);

    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/complete")->assertOk();

    // The fare goes to the owner, not the hired driver.
    expect(balance($owner))->toBe(9000)->and(balance($hired))->toBe(0);

    api($owner)->getJson('/api/v1/fleet/earnings')->assertOk()
        ->assertJsonPath('data.net', 9000)->assertJsonPath('data.commission', 1000)
        ->assertJsonPath("data.by_vehicle.{$car->id}", 9000)->assertJsonPath("data.by_driver.{$hired->id}", 9000);

    api($hired)->getJson('/api/v1/fleet/earnings')->assertStatus(403);
    $manifest = api($hired)->getJson("/api/v1/driver/trips/{$trip->id}")->assertOk()->json();
    expect(json_encode($manifest))->not->toContain('fare_total')->not->toContain('commission');
});

it('holds the last seat for whoever books first when two people try at once', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['seats_offered' => 1]);
    $trip = tripOf($plan);
    $stops = stopIds($plan);
    $service = app(BookingService::class);

    $service->book(passenger(10000), $trip, $stops[0], $stops[2]);

    // The second caller still holds a stale copy of the trip showing a free seat.
    expect($trip->seats_booked)->toBe(0);
    expect(fn () => $service->book(passenger(10000), $trip, $stops[0], $stops[2]))
        ->toThrow(ValidationException::class);
    expect(tripOf($plan)->seats_booked)->toBe(1);
});
