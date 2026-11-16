<?php

use App\Models\Booking;
use App\Models\CommuteRequest;
use App\Models\RentalBooking;
use App\Models\RentalListing;
use App\Models\RoutePlan;
use App\Models\Vehicle;
use App\Services\BookingService;
use App\Services\RentalService;

/** The route form as the website sends it: money in taka. */
function routeForm(Vehicle $vehicle, array $overrides = []): array
{
    return $overrides + [
        'vehicle_id' => $vehicle->id, 'service_type' => 'commute',
        'stops' => [
            ['pickup_point_id' => point('Bashundhara Gate')->id, 'offset_minutes' => 0],
            ['pickup_point_id' => point('Gulshan 2 Circle')->id, 'offset_minutes' => 20],
            ['pickup_point_id' => point('Gulshan 1 Circle')->id, 'offset_minutes' => 30],
        ],
        'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'departure_time' => '09:00', 'seats_offered' => 3, 'fare_per_seat' => 100,
    ];
}

it('lets a driver post a route on the website, with fares in taka', function () {
    [$driver, $car] = driver();

    web($driver)->get('/app/routes/create')->assertOk()->assertSee('Stops, in order')->assertSee('Bashundhara Gate');

    web($driver)->from('/app/routes/create')->post('/app/routes', routeForm($car, ['fare_per_seat' => 900]))
        ->assertRedirect('/app/routes/create')->assertSessionHasErrors('fare_per_seat');

    web($driver)->post('/app/routes', routeForm($car, ['weekly_price' => 630]))->assertRedirect('/app/routes')->assertSessionHas('success');

    $plan = RoutePlan::sole();
    expect($plan->fare_per_seat)->toBe(10000)->and($plan->weekly_price)->toBe(63000)->and($plan->trips()->count())->toBe(31);

    web($driver)->get('/app/routes')->assertOk()->assertSee('Bashundhara Gate → Gulshan 1 Circle')->assertSee('৳100')->assertSee('google.com/maps', false);

    web($driver)->post("/app/routes/{$plan->id}/toggle")->assertSessionHas('success');
    expect($plan->fresh()->status)->toBe('paused');
    [$other] = driver();
    web($other)->post("/app/routes/{$plan->id}/toggle")->assertForbidden();
});

it('shows the demand map to drivers', function () {
    [$driver] = driver();
    foreach ([1, 2] as $i) {
        CommuteRequest::create(['user_id' => passenger()->id, 'origin_area_id' => point('Badda Link Road')->area_id, 'destination_area_id' => point('Banani Road 11')->area_id, 'arrive_by' => '09:00', 'days_of_week' => [1], 'max_fare' => 9000]);
    }

    web($driver)->get('/app/demand')->assertOk()->assertSee('Badda → Banani')->assertSee('people')->assertSee('৳90');
});

it('runs a trip from the driver screen: start, arrive, board by code, no-show, complete, then the passenger rates', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $trip = tripOf($plan);
    $stops = stopIds($plan);
    $rider = passenger(10000, ['name' => 'Ayesha Siddiqua']);
    $absent = passenger(10000);
    $booking = app(BookingService::class)->book($rider, $trip, $stops[0], $stops[2]);
    $missing = app(BookingService::class)->book($absent, $trip, $stops[0], $stops[2]);

    web($driver)->get('/app/driver/trips')->assertOk()->assertSee('Bashundhara Gate → Gulshan 1 Circle')->assertSee('2');
    web($driver)->get("/app/driver/trips/{$trip->id}")->assertOk()
        ->assertSee('Ayesha Siddiqua')->assertSee($rider->phone)->assertSee('Start trip')->assertSee('google.com/maps', false)
        ->assertDontSee($booking->boarding_code.'"', false);

    [$stranger] = driver();
    web($stranger)->get("/app/driver/trips/{$trip->id}")->assertForbidden();

    web($driver)->post("/app/driver/trips/{$trip->id}/start")->assertSessionHasErrors('trip');   // too early
    $this->travelTo('2026-11-16 08:55:00');
    web($driver)->post("/app/driver/trips/{$trip->id}/start")->assertSessionHas('success');
    web($driver)->post("/app/driver/trips/{$trip->id}/stops/{$stops[0]}/arrive")->assertSessionHas('success');
    web($driver)->post("/app/driver/trips/{$trip->id}/location", ['lat' => 23.81, 'lng' => 90.42])->assertSessionHas('success');

    web($driver)->post("/app/driver/trips/{$trip->id}/bookings/{$booking->id}/board", ['code' => '0000'.$booking->boarding_code])->assertSessionHasErrors('code');
    web($driver)->post("/app/driver/trips/{$trip->id}/bookings/{$booking->id}/board", ['code' => $booking->boarding_code])->assertSessionHas('success');
    web($driver)->post("/app/driver/trips/{$trip->id}/bookings/{$missing->id}/no-show")->assertSessionHasErrors('booking');  // must wait
    $this->travelTo('2026-11-16 09:00:00');
    web($driver)->post("/app/driver/trips/{$trip->id}/bookings/{$missing->id}/no-show")->assertSessionHas('success');

    // The passenger's booking page now shows the vehicle's live position.
    web($rider)->get("/app/bookings/{$booking->id}")->assertOk()->assertSee('Vehicle position updated');

    $this->travelTo('2026-11-16 09:30:00');
    web($driver)->post("/app/driver/trips/{$trip->id}/complete")->assertSessionHas('success');
    expect(balance($driver))->toBe(18000)->and($booking->fresh()->status)->toBe('completed');

    web($rider)->get("/app/bookings/{$booking->id}")->assertSee('Rate your driver');
    web($rider)->post("/app/bookings/{$booking->id}/rate", ['stars' => 5, 'comment' => 'On time'])->assertSessionHas('success');
    web($rider)->post("/app/bookings/{$booking->id}/rate", ['stars' => 1])->assertSessionHasErrors('stars');
    expect((float) $driver->fresh()->rating_avg)->toBe(5.0);

    web($driver)->get('/app/wallet')->assertSee('Trip earning');
});

it('lets a driver cancel a trip with a reason, refunding passengers', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(10000);
    app(BookingService::class)->book($rider, tripOf($plan), stopIds($plan)[0], stopIds($plan)[2]);

    web($driver)->post('/app/driver/trips/'.tripOf($plan)->id.'/cancel')->assertSessionHasErrors('reason');
    web($driver)->post('/app/driver/trips/'.tripOf($plan)->id.'/cancel', ['reason' => 'Car broke down'])->assertSessionHas('success');

    expect(balance($rider))->toBe(10000)->and(tripOf($plan)->status)->toBe('cancelled');
});

it('gives a fleet owner the whole picture and a hired driver only the trips', function () {
    $owner = fleetOwner();
    [$hired] = driver('hired', attributes: ['name' => 'Jamal Mia']);
    $car = vehicle($owner, 'car', $owner->fleet);

    web($owner)->post('/app/fleet/drivers', ['phone' => passenger()->phone])->assertSessionHasErrors('phone');   // not a verified driver
    web($owner)->post('/app/fleet/drivers', ['phone' => $hired->phone])->assertSessionHas('success');

    web($owner)->from('/app/routes/create')->post('/app/routes', routeForm($car))->assertSessionHasErrors('driver_user_id');
    web($owner)->post('/app/routes', routeForm($car, ['driver_user_id' => $hired->id]))->assertRedirect('/app/routes');
    $plan = RoutePlan::sole();
    $trip = tripOf($plan);
    $booking = app(BookingService::class)->book(passenger(10000), $trip, stopIds($plan)[0], stopIds($plan)[2]);

    // The hired driver drives; the owner watches.
    web($hired)->get('/app/routes')->assertForbidden();
    web($hired)->get('/app/fleet')->assertForbidden();
    web($hired)->get('/app')->assertOk()->assertSee('Trips you are driving')->assertDontSee('My routes');
    $this->travelTo('2026-11-16 08:55:00');
    web($hired)->post("/app/driver/trips/{$trip->id}/start")->assertSessionHas('success');

    web($owner)->get('/app/fleet')->assertOk()->assertSee('Test Fleet')->assertSee('Jamal Mia')->assertSee('in progress')->assertSee('Car model');

    web($hired)->post("/app/driver/trips/{$trip->id}/bookings/{$booking->id}/board", ['code' => $booking->boarding_code]);
    web($hired)->post("/app/driver/trips/{$trip->id}/complete")->assertSessionHas('success');

    expect(balance($owner))->toBe(9000)->and(balance($hired))->toBe(0);
    web($owner)->get('/app/fleet')->assertSee('৳90')->assertSee('Yes');   // net earnings, arrived on time

    web($owner)->delete("/app/fleet/drivers/{$hired->id}")->assertSessionHas('success');
    expect($owner->fleet->hasActiveDriver($hired->id))->toBeFalse();
});

it('runs a rental from the owner side: list, accept, hand over, take back, claim', function () {
    $owner = rentalOwner();
    $car = vehicle($owner, 'car');
    $city = point('Gulshan 1 Circle')->area->city_id;
    $form = ['vehicle_id' => $car->id, 'city_id' => $city, 'mode' => 'both', 'price_per_hour' => 300, 'price_per_day' => 3000, 'deposit' => 5000, 'pickup_address' => 'Road 11, Banani'];

    web($owner)->get('/app/listings')->assertOk()->assertSee('Car model');
    web($owner)->post('/app/listings', ['price_per_hour' => 5] + $form)->assertSessionHasErrors('price_per_hour');
    web($owner)->post('/app/listings', $form)->assertSessionHas('success');

    $listing = RentalListing::sole();
    expect($listing->price_per_hour)->toBe(30000)->and($listing->deposit)->toBe(500000);

    $renter = passenger(700000, ['name' => 'Tanvir Ahmed']);
    web($renter)->post("/app/rentals/{$listing->id}/request", ['mode' => 'with_driver', 'starts_at' => '2026-11-18 10:00', 'ends_at' => '2026-11-18 15:00'])->assertRedirect();
    $rental = RentalBooking::sole();
    $act = fn (string $action, array $data = []) => web($owner)->post("/app/rental-bookings/{$rental->id}/{$action}", $data);

    web($owner)->get('/app/rental-requests')->assertOk()->assertSee('Tanvir Ahmed')->assertSee('Accept')->assertDontSee($renter->phone);
    $act('accept')->assertSessionHas('success');
    web($owner)->get('/app/rental-requests')->assertSee($renter->phone)->assertSee('Hand over vehicle');

    $this->travelTo('2026-11-18 10:00:00');
    $act('hand-over', ['odometer_km' => 42000, 'fuel_percent' => 80])->assertSessionHas('success');
    $this->travelTo('2026-11-18 16:30:00');   // 90 minutes late
    $act('take-back', ['odometer_km' => 42100, 'notes' => 'Scratch on door'])->assertSessionHas('success');
    expect($rental->fresh()->late_fee)->toBe(90000);

    $act('claim', ['amount_claimed' => 9000, 'description' => 'Too much'])->assertSessionHasErrors('amount_claimed');
    $act('claim', ['amount_claimed' => 1000, 'description' => 'Scratch on the left door'])->assertSessionHas('success');
    $act('close')->assertSessionHasErrors('booking');   // waits for the admin's decision
    web($renter)->get('/app/my-rentals')->assertSee('Damage claim of ৳1,000');

    app(RentalService::class)->resolveClaim($rental->damageClaim, null, 60000);
    expect($rental->fresh()->status)->toBe('closed')
        ->and(balance($renter))->toBe(700000 - 150000 - 90000 - 60000)
        ->and(balance($owner))->toBe(132000 + 90000 + 60000);

    web($renter)->post("/app/rental-bookings/{$rental->id}/rate", ['stars' => 4])->assertSessionHas('success');
    $act('rate', ['stars' => 5])->assertSessionHas('success');
    expect((float) $owner->fresh()->rating_avg)->toBe(4.0);

    web($owner)->post("/app/listings/{$listing->id}/toggle")->assertSessionHas('success');
    expect($listing->fresh()->status)->toBe('paused');
    web(rentalOwner())->post("/app/listings/{$listing->id}/toggle")->assertForbidden();
});
