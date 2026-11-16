<?php

use App\Models\CommuteRequest;
use App\Models\FareRule;
use App\Models\RoutePlan;
use App\Models\Trip;

it('lets a verified driver post a route and puts the coming trips on sale', function () {
    [$driver, $car] = driver();

    $response = api($driver)->postJson('/api/v1/route-plans', planData($car, ['weekly_price' => 60000]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.driver_type', 'professional')
        ->assertJsonCount(3, 'data.stops');

    $plan = RoutePlan::find($response->json('data.id'));

    // About 5 km by the seeded coordinates; today 09:00 is still ahead, so 31 days of trips.
    expect($plan->distance_km)->toBeGreaterThan(4.5)->toBeLessThan(5.5)
        ->and($plan->title)->toBe('Bashundhara Gate → Gulshan 1 Circle')
        ->and($plan->trips()->count())->toBe(31)
        ->and(tripOf($plan)->seats_total)->toBe(3);

    api($driver)->getJson('/api/v1/route-plans')->assertOk()->assertJsonCount(1, 'data');
});

it('keeps fares inside the limits the admin set', function () {
    [$driver, $car] = driver();

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 50000]))
        ->assertStatus(422)->assertJsonValidationErrors('fare_per_seat');
    api($driver)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 500]))
        ->assertStatus(422)->assertJsonValidationErrors('fare_per_seat');

    // The admin raises the ceiling; the same fare is now accepted.
    FareRule::create([
        'vehicle_category_id' => $car->vehicle_category_id, 'service_type' => 'commute',
        'min_per_km' => 500, 'max_per_km' => 20000, 'effective_from' => today(),
    ]);
    api($driver)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 50000]))->assertCreated();
});

it('ignores a fare rule that has not come into force yet', function () {
    [$driver, $car] = driver();
    FareRule::create([
        'vehicle_category_id' => $car->vehicle_category_id, 'service_type' => 'commute',
        'min_per_km' => 500, 'max_per_km' => 20000, 'effective_from' => today()->addWeek(),
    ]);

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 50000]))->assertStatus(422);
});

it('caps office-going owners at cost-sharing fares, three seats and two routes', function () {
    [$owner, $car] = driver('office_owner');

    // 100 taka is fine for a professional but above the owner cap for ~5 km.
    api($owner)->postJson('/api/v1/route-plans', planData($car))->assertStatus(422)->assertJsonValidationErrors('fare_per_seat');
    api($owner)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 6000, 'seats_offered' => 4]))
        ->assertStatus(422)->assertJsonValidationErrors('seats_offered');

    api($owner)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 6000]))->assertCreated();
    api($owner)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 6000, 'departure_time' => '18:00']))->assertCreated();
    api($owner)->postJson('/api/v1/route-plans', planData($car, ['fare_per_seat' => 6000, 'departure_time' => '21:00']))->assertStatus(422);
});

it('limits a biker to one passenger', function () {
    [$biker, $bike] = driver('biker', 'bike');

    api($biker)->postJson('/api/v1/route-plans', planData($bike, ['fare_per_seat' => 4000, 'seats_offered' => 2]))
        ->assertStatus(422)->assertJsonValidationErrors('seats_offered');
    api($biker)->postJson('/api/v1/route-plans', planData($bike, ['fare_per_seat' => 4000, 'seats_offered' => 1]))->assertCreated();
});

it('refuses routes from passengers, on unverified vehicles and on other people\'s vehicles', function () {
    [$driver, $car] = driver();
    [$other, $otherCar] = driver();
    $pending = vehicle($driver, 'car', status: 'pending');

    api(passenger())->postJson('/api/v1/route-plans', planData($car))->assertStatus(403);
    api($driver)->postJson('/api/v1/route-plans', planData($pending))->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
    api($driver)->postJson('/api/v1/route-plans', planData($otherCar))->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
    api($other)->getJson('/api/v1/route-plans/'.plan($driver, $car)->id)->assertStatus(403);
});

it('allows routes at any time of day and on chosen days only', function () {
    [$driver, $car] = driver();

    $plan = plan($driver, $car, ['departure_time' => '23:30', 'days_of_week' => [5, 6]]);

    expect($plan->trips()->count())->toBeGreaterThan(7)
        ->and($plan->trips()->get()->every(fn (Trip $t) => in_array($t->date->dayOfWeekIso, [5, 6])))->toBeTrue()
        ->and($plan->trips()->first()->departure_at->format('H:i'))->toBe('23:30');
});

it('creates a single trip for a one-off route', function () {
    [$driver, $car] = driver();

    $plan = plan($driver, $car, ['start_date' => '2026-11-20', 'end_date' => '2026-11-20']);

    expect($plan->trips()->count())->toBe(1)->and($plan->trips()->first()->date->toDateString())->toBe('2026-11-20');
});

it('separates city routes from intercity routes', function () {
    [$driver, $car] = driver();
    $intercity = [
        ['pickup_point_id' => point('Sayedabad Bus Terminal')->id],
        ['pickup_point_id' => point('Kandirpar Circle')->id, 'offset_minutes' => 150],
        ['pickup_point_id' => point('GEC Circle')->id, 'offset_minutes' => 330],
    ];

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['stops' => $intercity]))
        ->assertStatus(422)->assertJsonValidationErrors('service_type');
    api($driver)->postJson('/api/v1/route-plans', planData($car, ['service_type' => 'intercity']))
        ->assertStatus(422)->assertJsonValidationErrors('service_type');

    $response = api($driver)->postJson('/api/v1/route-plans', planData($car, [
        'service_type' => 'intercity', 'stops' => $intercity, 'fare_per_seat' => 300000,
        'luggage_kg_included' => 10, 'extra_luggage_fee_per_kg' => 2000,
    ]))->assertCreated();

    expect(RoutePlan::find($response->json('data.id'))->distance_km)->toBeGreaterThan(250);
});

it('checks weekly, monthly and yearly prices against the discount limits', function () {
    [$driver, $car] = driver();
    // 7 days x 100 taka = 700 taka a week at full price; at most 15% off.

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['weekly_price' => 40000]))
        ->assertStatus(422)->assertJsonValidationErrors('weekly_price');
    api($driver)->postJson('/api/v1/route-plans', planData($car, ['weekly_price' => 80000]))
        ->assertStatus(422)->assertJsonValidationErrors('weekly_price');

    api($driver)->postJson('/api/v1/route-plans', planData($car, [
        'weekly_price' => 60000, 'monthly_price' => 220000, 'yearly_price' => 2400000,
    ]))->assertCreated()->assertJsonPath('data.yearly_price', 2400000);
});

it('requires stops in time order at real pickup points', function () {
    [$driver, $car] = driver();
    $stops = planData($car)['stops'];
    $stops[2]['offset_minutes'] = 10;

    api($driver)->postJson('/api/v1/route-plans', planData($car, ['stops' => $stops]))->assertStatus(422)->assertJsonValidationErrors('stops');
    api($driver)->postJson('/api/v1/route-plans', planData($car, ['stops' => [['pickup_point_id' => 99999], ['pickup_point_id' => 99998, 'offset_minutes' => 5]]]))
        ->assertStatus(422)->assertJsonValidationErrors('stops');
});

it('lets a fleet owner run a vehicle with a hired driver who only follows the plan', function () {
    $owner = fleetOwner();
    [$hired] = driver('hired');
    [$outsider] = driver('hired');
    $car = vehicle($owner, 'car', $owner->fleet);
    $owner->fleet->drivers()->create(['user_id' => $hired->id]);

    // The driver must belong to the fleet.
    api($owner)->postJson('/api/v1/route-plans', planData($car, ['driver_user_id' => $outsider->id]))
        ->assertStatus(422)->assertJsonValidationErrors('driver_user_id');

    $planId = api($owner)->postJson('/api/v1/route-plans', planData($car, ['driver_user_id' => $hired->id]))
        ->assertCreated()->assertJsonPath('data.driver_user_id', $hired->id)->json('data.id');
    $plan = RoutePlan::find($planId);

    expect($plan->owner_user_id)->toBe($owner->id)->and($plan->fleet_id)->toBe($owner->fleet->id);

    // The hired driver sees the trip but cannot post or see route plans.
    api($hired)->getJson('/api/v1/driver/trips')->assertOk()->assertJsonCount(1, 'data');
    api($hired)->postJson('/api/v1/route-plans', planData($car))->assertStatus(403);
    api($hired)->getJson("/api/v1/route-plans/{$planId}")->assertStatus(403);
    api($outsider)->getJson('/api/v1/driver/trips/'.tripOf($plan)->id)->assertStatus(403);
});

it('stops creating trips while a route is paused', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);

    api($driver)->postJson("/api/v1/route-plans/{$plan->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');

    $this->travel(5)->days();
    $this->artisan('rideme:generate-trips')->assertSuccessful();
    expect($plan->trips()->count())->toBe(31);

    api($driver)->postJson("/api/v1/route-plans/{$plan->id}/resume")->assertOk();
    expect($plan->trips()->count())->toBe(36);
});

it('requires a female driver for a women-only route', function () {
    [$man, $car] = driver(attributes: ['gender' => 'male']);
    [$woman, $herCar] = driver(attributes: ['gender' => 'female']);

    api($man)->postJson('/api/v1/route-plans', planData($car, ['women_only' => true]))->assertStatus(422)->assertJsonValidationErrors('women_only');
    api($woman)->postJson('/api/v1/route-plans', planData($herCar, ['women_only' => true]))->assertCreated();
});

it('shows drivers the demand map as counts and never to passengers', function () {
    $from = point('Bashundhara Gate')->area_id;
    $to = point('Gulshan 1 Circle')->area_id;
    $payload = ['origin_area_id' => $from, 'destination_area_id' => $to, 'arrive_by' => '09:30', 'days_of_week' => [1, 2, 3, 4, 5], 'max_fare' => 12000];

    foreach ([1, 2, 3] as $i) {
        api(passenger())->postJson('/api/v1/commute-requests', $payload)->assertCreated();
    }
    $another = passenger();
    api($another)->postJson('/api/v1/commute-requests', ['arrive_by' => '10:00'] + $payload)->assertCreated();

    api($another)->getJson('/api/v1/demand')->assertStatus(403);

    [$driver] = driver();
    $response = api($driver)->getJson('/api/v1/demand')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.people', 3)
        ->assertJsonPath('data.0.origin', 'Bashundhara')
        ->assertJsonPath('data.0.arrive_by', '09:30')
        ->assertJsonPath('data.0.average_max_fare', 12000);

    expect(json_encode($response->json()))->not->toContain($another->phone);

    // Closing a request removes it from demand.
    $request = CommuteRequest::where('user_id', $another->id)->first();
    api($another)->deleteJson("/api/v1/commute-requests/{$request->id}")->assertNoContent();
    api($driver)->getJson('/api/v1/demand')->assertJsonCount(1, 'data');
});

it('matches a commute request to suitable routes', function () {
    [$driver, $car] = driver();
    $good = plan($driver, $car, ['weekly_price' => 60000]);          // arrives 09:30
    [$late, $lateCar] = driver();
    plan($late, $lateCar, ['departure_time' => '11:00']);              // too late
    [$weekend, $weekendCar] = driver();
    plan($weekend, $weekendCar, ['days_of_week' => [6, 7]]);           // wrong days

    $user = passenger();
    $id = api($user)->postJson('/api/v1/commute-requests', [
        'origin_area_id' => point('Bashundhara Gate')->area_id, 'destination_area_id' => point('Gulshan 1 Circle')->area_id,
        'arrive_by' => '09:30', 'days_of_week' => [1, 2, 3, 4, 5], 'max_fare' => 12000,
    ])->json('data.id');

    api($user)->getJson("/api/v1/commute-requests/{$id}/matches")->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.route_plan_id', $good->id)
        ->assertJsonPath('data.0.fare', 10000)
        ->assertJsonPath('data.0.plans.weekly', 60000);

    api(passenger())->getJson("/api/v1/commute-requests/{$id}/matches")->assertStatus(403);
});

it('finds trips by place, date, fare and arrival time', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    [$evening, $eveningCar] = driver();
    plan($evening, $eveningCar, ['departure_time' => '18:00', 'fare_per_seat' => 12000]);
    [$woman, $herCar] = driver(attributes: ['gender' => 'female']);
    plan($woman, $herCar, ['women_only' => true, 'departure_time' => '08:00']);

    $query = fn (array $extra = []) => '/api/v1/search/trips?'.http_build_query($extra + [
        'date' => '2026-11-16', 'from_area_id' => point('Bashundhara Gate')->area_id, 'to_area_id' => point('Gulshan 1 Circle')->area_id,
    ]);

    $man = passenger(attributes: ['gender' => 'male']);
    api($man)->getJson($query())->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.fare', 10000)->assertJsonPath('data.0.seats_left', 3)
        ->assertJsonPath('data.0.from_stop.name', 'Bashundhara Gate');

    api($man)->getJson($query(['max_fare' => 11000]))->assertJsonCount(1, 'data');
    api($man)->getJson($query(['arrive_by' => '10:00']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.trip_id', tripOf($plan)->id);

    // Women see the women-only route too.
    api(passenger(attributes: ['gender' => 'female']))->getJson($query())->assertJsonCount(3, 'data');

    // Boarding half way costs less; the wrong direction finds nothing.
    api($man)->getJson($query(['from_area_id' => point('Gulshan 2 Circle')->area_id]))->assertOk();
    api($man)->getJson('/api/v1/search/trips?'.http_build_query([
        'date' => '2026-11-16', 'from_area_id' => point('Gulshan 1 Circle')->area_id, 'to_area_id' => point('Bashundhara Gate')->area_id,
    ]))->assertJsonCount(0, 'data');
    api($man)->getJson('/api/v1/search/trips?'.http_build_query([
        'date' => '2026-11-16', 'from_city_id' => point('Bashundhara Gate')->area->city_id, 'to_area_id' => point('Gulshan 1 Circle')->area_id, 'service_type' => 'commute',
    ]))->assertJsonCount(2, 'data');
});

it('serves the reference data the app needs', function () {
    $user = passenger();

    api($user)->getJson('/api/v1/cities')->assertOk()->assertJsonCount(3, 'data');
    api($user)->getJson('/api/v1/pickup-points?area_id='.point('Gulshan 1 Circle')->area_id)->assertOk()->assertJsonCount(2, 'data');
    api($user)->getJson('/api/v1/vehicle-categories')->assertOk()->assertJsonCount(5, 'data');
    api($user)->getJson('/api/v1/fare-rules')->assertOk()->assertJsonCount(15, 'data');
});
