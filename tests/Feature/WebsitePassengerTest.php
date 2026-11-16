<?php

use App\Models\Booking;
use App\Models\CommuteRequest;
use App\Models\RentalBooking;
use App\Models\Subscription;

beforeEach(function () {
    [$this->driver, $this->car] = driver(attributes: ['name' => 'Karim Uddin']);
    $this->plan = plan($this->driver, $this->car, ['weekly_price' => 63000]);
    $this->stops = stopIds($this->plan);
    $this->rider = passenger(500000);
    $this->query = http_build_query([
        'from_area_id' => point('Bashundhara Gate')->area_id, 'to_area_id' => point('Gulshan 1 Circle')->area_id, 'date' => '2026-11-16',
    ]);
});

it('opens every passenger screen', function (string $path) {
    web($this->rider)->get($path)->assertOk();
})->with(['/app', '/app/rides', '/app/bookings', '/app/plans', '/app/commute', '/app/rentals', '/app/my-rentals', '/app/wallet', '/app/account', '/app/notifications', '/app/verification']);

it('keeps a passenger out of the driver and owner screens', function (string $path) {
    web($this->rider)->get($path)->assertForbidden();
})->with(['/app/driver/trips', '/app/routes', '/app/routes/create', '/app/demand', '/app/fleet', '/app/listings', '/app/rental-requests']);

it('finds a ride and shows the route on Google Maps with its pickup points, start and end', function () {
    $trip = tripOf($this->plan);

    web($this->rider)->get("/app/rides?{$this->query}")->assertOk()
        ->assertSee('1 trip found')->assertSee('Bashundhara Gate → Gulshan 1 Circle')->assertSee('৳100')->assertSee('Karim Uddin')->assertSee('weekly plan');

    // Without a Maps key: Google's embedded directions map from the first stop to the last, through the pickup point.
    $page = web($this->rider)->get("/app/trips/{$trip->id}?from={$this->stops[1]}&to={$this->stops[2]}")->assertOk()
        ->assertSee('https://www.google.com/maps?saddr=23.813%2C90.425', false)
        ->assertSee('output=embed', false)
        ->assertSee('Open in Google Maps')
        ->assertSeeInOrder(['Start:', 'Bashundhara Gate', 'End:', 'Gulshan 1 Circle', '1 pickup point between'])
        ->assertSee('you get on')->assertSee('Subscribe');
    expect($page->getContent())->toContain('23.7947%2C90.4144');   // the middle pickup point is a waypoint

    // With a key: the interactive map with a marker for every stop.
    config(['services.google_maps.key' => 'TEST-KEY']);
    web($this->rider)->get("/app/trips/{$trip->id}")->assertOk()
        ->assertSee('maps.googleapis.com/maps/api/js?key=TEST-KEY', false)
        ->assertSee('data-route-map', false)->assertSee('Gulshan 2 Circle')->assertDontSee('output=embed', false);
});

it('books a seat on the website and shows the boarding code and map on the booking page', function () {
    $trip = tripOf($this->plan);

    web($this->rider)->post("/app/trips/{$trip->id}/book", [
        'from_stop_id' => $this->stops[0], 'to_stop_id' => $this->stops[2], 'seats' => 2, 'payment_method' => 'wallet',
    ])->assertRedirect()->assertSessionHas('success');

    $booking = Booking::sole();
    expect($booking->seats)->toBe(2)->and(balance($this->rider))->toBe(480000);

    web($this->rider)->get("/app/bookings/{$booking->id}")->assertOk()
        ->assertSee($booking->boarding_code)->assertSee('google.com/maps', false)->assertSee($this->driver->phone)->assertSee('৳200');
    web($this->rider)->get('/app')->assertSee('Your next ride')->assertSee($booking->boarding_code);
    web($this->rider)->get('/app/bookings')->assertSee('Bashundhara Gate → Gulshan 1 Circle');
    web(passenger())->get("/app/bookings/{$booking->id}")->assertForbidden();

    web($this->rider)->post("/app/bookings/{$booking->id}/cancel")->assertSessionHas('success');
    expect($booking->fresh()->status)->toBe('cancelled')->and(balance($this->rider))->toBe(500000);
    web($this->rider)->get("/app/bookings/{$booking->id}")->assertOk()->assertDontSee($booking->boarding_code);
});

it('shows the booking form errors on the page instead of failing', function () {
    $trip = tripOf($this->plan);

    web(passenger(100))->from("/app/trips/{$trip->id}")->post("/app/trips/{$trip->id}/book", [
        'from_stop_id' => $this->stops[0], 'to_stop_id' => $this->stops[2], 'payment_method' => 'wallet',
    ])->assertRedirect("/app/trips/{$trip->id}")->assertSessionHasErrors('wallet');

    web(passenger(100))->followingRedirects()->from("/app/trips/{$trip->id}")->post("/app/trips/{$trip->id}/book", [
        'from_stop_id' => $this->stops[0], 'to_stop_id' => $this->stops[2], 'payment_method' => 'wallet',
    ])->assertOk()->assertSee('Insufficient wallet balance.');
});

it('picks seats on a bus seat map', function () {
    $owner = fleetOwner();
    [$hired] = driver('hired');
    $owner->fleet->drivers()->create(['user_id' => $hired->id]);
    $bus = plan($owner, vehicle($owner, 'bus', $owner->fleet), [
        'driver_user_id' => $hired->id, 'service_type' => 'bus', 'seats_offered' => 40, 'fare_per_seat' => 3000,
        'stops' => [['pickup_point_id' => point('Mirpur 10 Circle')->id], ['pickup_point_id' => point('Gulshan 1 Circle')->id, 'offset_minutes' => 50]],
    ]);
    $trip = tripOf($bus);
    $stops = stopIds($bus);

    web($this->rider)->get("/app/trips/{$trip->id}")->assertOk()->assertSee('Choose your seats')->assertSee('seatPicker', false);
    web($this->rider)->post("/app/trips/{$trip->id}/book", ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[1], 'seat_labels' => ['B1', 'B2'], 'payment_method' => 'wallet'])->assertRedirect();

    expect(Booking::sole()->seatsTaken->pluck('seat_label')->all())->toBe(['B1', 'B2']);
    web($this->rider)->get('/app/bookings/'.Booking::sole()->id)->assertSee('2 (B1, B2)');
});

it('buys a weekly plan, skips a day and cancels the plan', function () {
    web($this->rider)->post('/app/plans', [
        'route_plan_id' => $this->plan->id, 'period' => 'weekly', 'from_stop_id' => $this->stops[0], 'to_stop_id' => $this->stops[2], 'auto_renew' => '1',
    ])->assertRedirect('/app/plans')->assertSessionHas('success');

    $subscription = Subscription::sole();
    expect($subscription->auto_renew)->toBeTrue()->and(balance($this->rider))->toBe(437000);
    web($this->rider)->get('/app/plans')->assertOk()->assertSee('৳630')->assertSee('0 of 1 skips used')->assertSee('auto-renew');

    $day = Booking::where('trip_id', tripOf($this->plan, '2026-11-19')->id)->first();
    web($this->rider)->post("/app/plans/{$subscription->id}/skip/{$day->id}")->assertSessionHas('success');
    expect(balance($this->rider))->toBe(446000);

    web(passenger())->post("/app/plans/{$subscription->id}/cancel")->assertForbidden();
    web($this->rider)->post("/app/plans/{$subscription->id}/cancel")->assertSessionHas('success');
    expect($subscription->fresh()->status)->toBe('cancelled');
});

it('posts a ride request and shows the routes that match it', function () {
    web($this->rider)->post('/app/commute', [
        'origin_area_id' => point('Bashundhara Gate')->area_id, 'destination_area_id' => point('Gulshan 1 Circle')->area_id,
        'arrive_by' => '09:30', 'days_of_week' => [1, 2, 3, 4, 5], 'max_fare' => 120,
    ])->assertSessionHas('success');

    $request = CommuteRequest::sole();
    expect($request->max_fare)->toBe(12000);

    web($this->rider)->get('/app/commute')->assertOk()->assertSee('Bashundhara → Gulshan')->assertSee('arrives 09:30')->assertSee('See trips');

    web($this->rider)->delete("/app/commute/{$request->id}")->assertSessionHas('success');
    expect($request->fresh()->status)->toBe('closed');
});

it('adds money, lists transactions and requests a payout', function () {
    config(['rideme.payments.auto_capture' => true]);
    $user = passenger();

    web($user)->post('/app/wallet/topup', ['amount' => 750])->assertSessionHas('success');
    expect(balance($user))->toBe(75000);

    web($user)->post('/app/wallet/payout', ['amount' => 9000, 'method' => 'bkash', 'account' => '017'])->assertSessionHasErrors('wallet');
    web($user)->post('/app/wallet/payout', ['amount' => 250, 'method' => 'bkash', 'account' => '01700000000'])->assertSessionHas('success');

    web($user)->get('/app/wallet')->assertOk()->assertSee('৳500')->assertSee('Wallet top-up')->assertSee('requested');
});

it('rents a vehicle from search to request', function () {
    fund($this->rider, 300000);   // rent plus the deposit is more than the starting balance
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    listing($owner, 'cycle');

    web($this->rider)->get('/app/rentals?category=car&starts_at=2026-11-18T10:00&ends_at=2026-11-18T15:00')->assertOk()
        ->assertSee('Car model')->assertSee('৳1,500 for your dates')->assertDontSee('Cycle model');
    web($this->rider)->get("/app/rentals/{$car->id}")->assertOk()->assertSee('Request this vehicle')->assertSee('google.com/maps', false);

    // Self-drive needs verified papers; with a driver does not.
    web($this->rider)->post("/app/rentals/{$car->id}/request", ['mode' => 'self_drive', 'starts_at' => '2026-11-18T10:00', 'ends_at' => '2026-11-18T15:00'])->assertSessionHasErrors('mode');
    web($this->rider)->post("/app/rentals/{$car->id}/request", ['mode' => 'with_driver', 'starts_at' => '2026-11-18T10:00', 'ends_at' => '2026-11-18T15:00'])->assertRedirect('/app/my-rentals');

    $rental = RentalBooking::sole();
    web($this->rider)->get('/app/my-rentals')->assertOk()->assertSee('Car model')->assertSee('requested')->assertDontSee($owner->phone);

    web($this->rider)->post("/app/rental-bookings/{$rental->id}/accept")->assertForbidden();      // only the owner
    web($this->rider)->post("/app/rental-bookings/{$rental->id}/cancel")->assertSessionHas('success');
    expect(balance($this->rider))->toBe(800000);
});
