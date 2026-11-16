<?php

use App\Models\Booking;
use App\Models\RoutePlan;
use App\Models\Subscription;
use App\Services\TripService;

/** A fleet bus on a city route: Mirpur -> Tejgaon -> Gulshan 1, 40 seats. @return array{0: RoutePlan, 1: App\Models\User, 2: App\Models\User} */
function busPlan(array $overrides = []): array
{
    $owner = fleetOwner();
    [$hired] = driver('hired');
    $bus = vehicle($owner, 'bus', $owner->fleet);
    $owner->fleet->drivers()->create(['user_id' => $hired->id]);

    $plan = plan($owner, $bus, $overrides + [
        'driver_user_id' => $hired->id, 'service_type' => 'bus', 'seats_offered' => 40, 'fare_per_seat' => 3000,
        'departure_time' => '08:00',
        'stops' => [
            ['pickup_point_id' => point('Mirpur 10 Circle')->id],
            ['pickup_point_id' => point('Tejgaon Satrasta')->id, 'offset_minutes' => 30],
            ['pickup_point_id' => point('Gulshan 1 Circle')->id, 'offset_minutes' => 50],
        ],
    ]);

    return [$plan, $owner, $hired];
}

/** Dhaka -> Cumilla -> Chattogram by car, daily at 07:00. */
function intercityPlan(): RoutePlan
{
    [$driver, $car] = driver();

    return plan($driver, $car, [
        'service_type' => 'intercity', 'fare_per_seat' => 300000, 'departure_time' => '07:00',
        'luggage_kg_included' => 10, 'extra_luggage_fee_per_kg' => 2000,
        'stops' => [
            ['pickup_point_id' => point('Sayedabad Bus Terminal')->id],
            ['pickup_point_id' => point('Kandirpar Circle')->id, 'offset_minutes' => 150],
            ['pickup_point_id' => point('GEC Circle')->id, 'offset_minutes' => 330],
        ],
    ]);
}

it('requires a bus or microbus for a bus route', function () {
    [$driver, $car] = driver();

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['service_type' => 'bus']))
        ->assertStatus(422)->assertJsonValidationErrors('service_type');
});

it('shows the seat map and lets passengers pick their seats on a bus', function () {
    [$plan] = busPlan();
    $trip = tripOf($plan);
    $stops = stopIds($plan);
    $payload = ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]];

    api(passenger())->getJson("/api/v1/trips/{$trip->id}")->assertOk()
        ->assertJsonCount(40, 'data.seat_map')->assertJsonPath('data.seat_map.0', ['label' => 'A1', 'taken' => false])
        ->assertJsonCount(3, 'data.stops');

    $first = passenger(50000);
    api($first)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload + ['seats' => 2, 'seat_labels' => ['A1', 'A2']])
        ->assertCreated()->assertJsonPath('data.seat_labels', ['A1', 'A2'])->assertJsonPath('data.fare_total', 6000);

    $second = passenger(50000);
    api($second)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload + ['seat_labels' => ['A2']])->assertStatus(422)->assertJsonValidationErrors('seat_labels'); // taken
    api($second)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload + ['seat_labels' => ['Z9']])->assertStatus(422);                                         // not on the bus
    api($second)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload + ['seats' => 2, 'seat_labels' => ['B1']])->assertStatus(422);                             // one seat for two people

    // No choice given: the next free seat is assigned.
    api($second)->postJson("/api/v1/trips/{$trip->id}/bookings", $payload)->assertCreated()->assertJsonPath('data.seat_labels', ['A3']);

    api(passenger())->getJson("/api/v1/trips/{$trip->id}")->assertJsonPath('data.seat_map.1.taken', true)->assertJsonPath('data.seats_left', 37);

    // A cancelled seat goes back on sale.
    $booking = Booking::where('user_id', $first->id)->first();
    api($first)->postJson("/api/v1/bookings/{$booking->id}/cancel")->assertOk();
    api(passenger(50000))->postJson("/api/v1/trips/{$trip->id}/bookings", $payload + ['seat_labels' => ['A1']])->assertCreated();
});

it('charges bus passengers for the distance they travel and boards them by QR ticket', function () {
    [$plan, $owner, $hired] = busPlan();
    $trip = tripOf($plan);
    $stops = stopIds($plan);
    $rider = passenger(50000);

    $response = api($rider)->postJson("/api/v1/trips/{$trip->id}/bookings", ['from_stop_id' => $stops[1], 'to_stop_id' => $stops[2]])->assertCreated();
    expect($response->json('data.fare_total'))->toBeLessThan(3000)->toBeGreaterThan(500);

    $this->travelTo('2026-11-16 07:50:00');
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/start")->assertOk();
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/bookings/{$response->json('data.id')}/board", ['code' => $response->json('data.ticket_code')])
        ->assertOk()->assertJsonPath('data.status', 'boarded');
    api($hired)->postJson("/api/v1/driver/trips/{$trip->id}/complete")->assertOk();

    // Bus commission is 8%.
    $fare = $response->json('data.fare_total');
    expect(balance($owner))->toBe($fare - (int) round($fare * 0.08));
});

it('handles intercity trips: part-way fares, luggage and staged cancellation refunds', function () {
    $plan = intercityPlan();
    $stops = stopIds($plan);
    $trip = tripOf($plan, '2026-11-18'); // Wednesday 07:00

    api(passenger())->getJson('/api/v1/search/trips?'.http_build_query([
        'date' => '2026-11-18', 'from_city_id' => point('Sayedabad Bus Terminal')->area->city_id,
        'to_city_id' => point('GEC Circle')->area->city_id, 'service_type' => 'intercity',
    ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.fare', 300000);

    // Dhaka to Cumilla only: well under half the full fare... but more than a quarter.
    $partWay = passenger(500000);
    $part = api($partWay)->postJson("/api/v1/trips/{$trip->id}/bookings", ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[1]])->assertCreated()->json('data.fare_total');
    expect($part)->toBeGreaterThan(75000)->toBeLessThan(160000);

    // 25 kg with 10 kg included: 15 kg extra at 20 taka.
    $loaded = passenger(500000);
    $booking = api($loaded)->postJson("/api/v1/trips/{$trip->id}/bookings", ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2], 'luggage_kg' => 25])
        ->assertCreated()->assertJsonPath('data.fare_total', 330000)->json('data.id');

    // 12 hours before departure: half back.
    $this->travelTo('2026-11-17 19:00:00');
    api($loaded)->postJson("/api/v1/bookings/{$booking}/cancel")->assertOk()->assertJsonPath('data.refunded_amount', 165000);
    expect(balance($loaded))->toBe(500000 - 330000 + 165000);

    // 3 hours before: nothing back.
    $this->travelTo('2026-11-18 04:00:00');
    $last = Booking::where('user_id', $partWay->id)->first();
    api($partWay)->postJson("/api/v1/bookings/{$last->id}/cancel")->assertOk()->assertJsonPath('data.refunded_amount', 0);
});

it('refunds an intercity booking in full a day or more ahead', function () {
    $plan = intercityPlan();
    $stops = stopIds($plan);
    $rider = passenger(300000);
    $id = api($rider)->postJson('/api/v1/trips/'.tripOf($plan, '2026-11-20')->id.'/bookings', ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])->json('data.id');

    api($rider)->postJson("/api/v1/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.refunded_amount', 300000);
    expect(balance($rider))->toBe(300000);
});

// ---- Subscriptions -------------------------------------------------------

it('sells a weekly plan that reserves the seat on every trip of the week', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $rider = passenger(100000);

    $response = api($rider)->postJson('/api/v1/subscriptions', [
        'route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2],
    ])->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.price', 63000)
        ->assertJsonPath('data.bookings_count', 7)->assertJsonPath('data.per_trip_value', 9000)
        ->assertJsonPath('data.ends_on', '2026-11-22');

    expect(balance($rider))->toBe(37000)
        ->and(Booking::where('user_id', $rider->id)->where('payment_method', 'subscription')->count())->toBe(7)
        ->and(tripOf($plan, '2026-11-20')->seats_booked)->toBe(1)
        ->and(tripOf($plan, '2026-11-23')->seats_booked)->toBe(0);

    api($rider)->getJson('/api/v1/subscriptions/'.$response->json('data.id'))->assertOk()->assertJsonCount(7, 'data.bookings');
    api(passenger())->getJson('/api/v1/subscriptions/'.$response->json('data.id'))->assertStatus(403);

    // A second plan on the same route for the same days is refused.
    api($rider)->postJson('/api/v1/subscriptions', ['route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])
        ->assertStatus(422);
});

it('refuses a plan the route does not offer, or the wallet cannot pay, without leaving anything behind', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $payload = ['route_plan_id' => $plan->id, 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]];

    api(passenger(900000))->postJson('/api/v1/subscriptions', $payload + ['period' => 'monthly'])->assertStatus(422)->assertJsonValidationErrors('period');
    api(passenger(1000))->postJson('/api/v1/subscriptions', $payload + ['period' => 'weekly'])->assertStatus(422)->assertJsonValidationErrors('wallet');

    expect(Subscription::count())->toBe(0)->and(Booking::count())->toBe(0)->and(tripOf($plan)->seats_booked)->toBe(0);
});

it('refuses a plan when a trip in the period is already full', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000, 'seats_offered' => 1]);
    $stops = stopIds($plan);
    api(passenger(10000))->postJson('/api/v1/trips/'.tripOf($plan, '2026-11-19')->id.'/bookings', ['from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])->assertCreated();

    $rider = passenger(100000);
    api($rider)->postJson('/api/v1/subscriptions', ['route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])
        ->assertStatus(422)->assertJsonValidationErrors('seats');

    expect(balance($rider))->toBe(100000)->and(Subscription::count())->toBe(0);
});

it('sells monthly and yearly plans and creates the trips they need', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['days_of_week' => [1, 2, 3, 4, 5], 'weekly_price' => 45000, 'monthly_price' => 160000, 'yearly_price' => 1800000]);
    $stops = stopIds($plan);
    $payload = ['route_plan_id' => $plan->id, 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]];

    // 30 days from Monday 16 Nov: 22 working days.
    api(passenger(200000))->postJson('/api/v1/subscriptions', $payload + ['period' => 'monthly'])
        ->assertCreated()->assertJsonPath('data.bookings_count', 22)->assertJsonPath('data.ends_on', '2026-12-15');

    // 365 days: trips are created a year ahead for the subscriber.
    $yearly = passenger(2000000);
    api($yearly)->postJson('/api/v1/subscriptions', $payload + ['period' => 'yearly'])
        ->assertCreated()->assertJsonPath('data.bookings_count', 261);

    expect($plan->trips()->count())->toBe(261)->and(balance($yearly))->toBe(200000);
});

it('prices a plan by the part of the route the passenger uses', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);

    $price = api(passenger(100000))->postJson('/api/v1/subscriptions', [
        'route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[1], 'to_stop_id' => $stops[2],
    ])->assertCreated()->json('data.price');

    expect($price)->toBeGreaterThan(20000)->toBeLessThan(32000);
});

it('lets a subscriber skip a day for credit, within the limit and before the cut-off', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $rider = passenger(63000);
    $id = api($rider)->postJson('/api/v1/subscriptions', ['route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])->json('data.id');

    $bookingOn = fn (string $date) => Booking::where('subscription_id', $id)->where('trip_id', tripOf($plan, $date)->id)->first();

    // A subscription day is skipped, not cancelled like a single booking.
    api($rider)->postJson('/api/v1/bookings/'.$bookingOn('2026-11-18')->id.'/cancel')->assertStatus(422);

    api($rider)->postJson("/api/v1/subscriptions/{$id}/bookings/".$bookingOn('2026-11-18')->id.'/skip')->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(balance($rider))->toBe(9000)->and(tripOf($plan, '2026-11-18')->seats_booked)->toBe(0);

    // A weekly plan allows one skip.
    api($rider)->postJson("/api/v1/subscriptions/{$id}/bookings/".$bookingOn('2026-11-19')->id.'/skip')->assertStatus(422);

    // Too close to departure.
    Subscription::find($id)->update(['skips_used' => 0]);
    $this->travelTo('2026-11-16 08:00:00');
    api($rider)->postJson("/api/v1/subscriptions/{$id}/bookings/".$bookingOn('2026-11-16')->id.'/skip')->assertStatus(422);
});

it('refunds the unused days, less the fee, when a plan is cancelled', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $rider = passenger(63000);
    $id = api($rider)->postJson('/api/v1/subscriptions', ['route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]])->json('data.id');

    // Two days used (Mon, Tue departed); five left at 90 taka, less 10%.
    $this->travelTo('2026-11-17 12:00:00');
    api($rider)->postJson("/api/v1/subscriptions/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(balance($rider))->toBe(40500)
        ->and(tripOf($plan, '2026-11-20')->seats_booked)->toBe(0)
        ->and(Booking::where('subscription_id', $id)->where('status', 'cancelled')->count())->toBe(5);

    api($rider)->postJson("/api/v1/subscriptions/{$id}/cancel")->assertStatus(422);
});

it('pays the driver per trip from a subscription and renews a plan set to auto-renew', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $rider = passenger(126000);
    $payload = ['route_plan_id' => $plan->id, 'period' => 'weekly', 'from_stop_id' => $stops[0], 'to_stop_id' => $stops[2]];
    $id = api($rider)->postJson('/api/v1/subscriptions', $payload + ['auto_renew' => true])->json('data.id');
    $once = api(fund(passenger(), 63000))->postJson('/api/v1/subscriptions', $payload)->json('data.id');

    // Monday's trip runs: the driver earns the day's value less 10%.
    $this->travelTo('2026-11-16 08:50:00');
    $service = app(TripService::class);
    $service->start(tripOf($plan));
    $booking = Booking::where('subscription_id', $id)->where('trip_id', tripOf($plan)->id)->first();
    $service->board(tripOf($plan), $booking, $booking->boarding_code);
    $service->complete(tripOf($plan));
    expect(balance($driver))->toBe(8100 + 8100); // the second subscriber did not show, and still pays

    // The week ends: the auto-renew plan continues, the other one ends.
    $this->travelTo('2026-11-23 00:20:00');
    $this->artisan('rideme:process-subscriptions')->assertSuccessful();

    expect(Subscription::find($id)->status)->toBe('expired')
        ->and(Subscription::find($once)->status)->toBe('expired')
        ->and(Subscription::where('user_id', $rider->id)->where('status', 'active')->count())->toBe(1)
        ->and(Subscription::where('status', 'active')->count())->toBe(1)
        ->and(balance($rider))->toBe(0)
        ->and(tripOf($plan, '2026-11-25')->seats_booked)->toBe(1);
});
