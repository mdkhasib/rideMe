<?php

use App\Models\CommuteRequest;
use App\Models\DemandAssignment;
use App\Models\RoutePlan;
use App\Services\DemandAssignmentService;
use App\Services\MapDataService;
use Illuminate\Validation\ValidationException;

/** A route over the same corridor, leaving at 07:30. */
function corridorRoute(array $overrides = []): array
{
    return [
        'stops' => [
            ['pickup_point_id' => point('Badda Link Road')->id],
            ['pickup_point_id' => point('Tejgaon Satrasta')->id, 'offset_minutes' => 25],
        ],
        'departure_time' => '07:30', 'days_of_week' => [7, 1, 2, 3, 4], 'fare_per_seat' => 6000,
    ] + $overrides;
}

it('takes a route request pinned on the map and finds the nearest pickup areas', function () {
    $rider = passenger();

    $id = api($rider)->postJson('/api/v1/commute-requests', pinnedRequest(['origin_label' => 'My home']))->assertCreated()
        ->assertJsonPath('data.purpose', 'school')->json('data.id');

    $request = CommuteRequest::find($id);
    expect($request->origin_area_id)->toBe(point('Badda Link Road')->area_id)
        ->and($request->destination_area_id)->toBe(point('Tejgaon Satrasta')->area_id)
        ->and($request->origin_label)->toBe('My home')
        ->and($request->destination_label)->toBe('Near Tejgaon Satrasta')
        ->and($request->origin_lat)->toBe(23.781);
});

it('still takes a route request by area, and refuses the ones that make no sense', function () {
    $rider = passenger();
    $areas = ['origin_area_id' => point('Badda Link Road')->area_id, 'destination_area_id' => point('Tejgaon Satrasta')->area_id, 'arrive_by' => '09:00', 'days_of_week' => [1]];

    api($rider)->postJson('/api/v1/commute-requests', $areas)->assertCreated()->assertJsonPath('data.purpose', 'office');
    api($rider)->postJson('/api/v1/commute-requests', ['destination_area_id' => $areas['origin_area_id']] + $areas)->assertStatus(422)->assertJsonValidationErrors('destination_area_id');
    api($rider)->postJson('/api/v1/commute-requests', ['arrive_by' => '09:00', 'days_of_week' => [1]])->assertStatus(422)->assertJsonValidationErrors(['origin_area_id', 'destination_area_id']);
    api($rider)->postJson('/api/v1/commute-requests', pinnedRequest(['destination_lat' => 23.7811, 'destination_lng' => 90.4271]))->assertStatus(422)->assertJsonValidationErrors('destination_lat');
    api($rider)->postJson('/api/v1/commute-requests', pinnedRequest(['origin_lat' => 51.5, 'origin_lng' => -0.1]))->assertStatus(422);
    api($rider)->postJson('/api/v1/commute-requests', pinnedRequest(['purpose' => 'holiday']))->assertStatus(422)->assertJsonValidationErrors('purpose');
    api(passenger(attributes: ['gender' => 'male']))->postJson('/api/v1/commute-requests', pinnedRequest(['women_only' => true]))->assertStatus(422)->assertJsonValidationErrors('women_only');
});

it('tells passengers when a driver posts a route that suits their request, and lists it as a match', function () {
    $rider = passenger();
    $unrelated = passenger();
    $id = api($rider)->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id');
    api($unrelated)->postJson('/api/v1/commute-requests', pinnedRequest(['arrive_by' => '14:00', 'origin_lat' => 23.8069, 'origin_lng' => 90.3687, 'destination_lat' => 23.7937, 'destination_lng' => 90.4066]));

    [$driver, $car] = driver();
    api($driver)->postJson('/api/v1/route-plans', planData($car, corridorRoute()))->assertCreated();

    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'route.match']);
    api($unrelated)->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
    api($rider)->getJson("/api/v1/commute-requests/{$id}/matches")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.fare', 6000);
});

it('draws routes, demand and drivers for everyone without naming anybody', function () {
    [$driver, $car] = driver(attributes: ['name' => 'Karim Uddin']);
    plan($driver, $car);
    $one = passenger(attributes: ['name' => 'Ayesha Secret']);
    $two = passenger(attributes: ['name' => 'Tanvir Secret']);
    api($one)->postJson('/api/v1/commute-requests', pinnedRequest(['origin_lat' => 23.78104, 'origin_lng' => 90.42701]));
    api($two)->postJson('/api/v1/commute-requests', pinnedRequest(['origin_lat' => 23.78096, 'origin_lng' => 90.42699]));
    api($one)->postJson('/api/v1/commute-requests', ['origin_area_id' => point('Mirpur 10 Circle')->area_id, 'destination_area_id' => point('Gulshan 1 Circle')->area_id, 'arrive_by' => '09:00', 'days_of_week' => [1]]);
    onlineDriver('bike', 23.78123, 90.41701, ['name' => 'Sohel Rana']);

    $body = api($one)->getJson('/api/v1/map')->assertOk()->json('data');

    expect($body['routes'])->toHaveCount(1)->and($body['routes'][0]['stops'])->toHaveCount(3)->and($body['routes'][0]['driver'])->toBe('Karim');

    // The two nearby pins fall into one group of two; the area-only request is placed at the middle of its area.
    $groups = collect($body['demand']);
    expect($groups)->toHaveCount(2)->and($groups->first()['people'])->toBe(2)->and($groups->first()['purpose'])->toBe('school')
        ->and($groups->first()['origin'])->toMatchArray(['lat' => 23.781, 'lng' => 90.427])
        ->and($groups->pluck('origin.name')->all())->toContain('Mirpur');
    expect($groups->first())->not->toHaveKey('request_ids');

    // Online drivers show as rounded dots with no name, plate or id.
    expect($body['drivers'])->toHaveCount(1)->and($body['drivers'][0])->toMatchArray(['category' => 'bike', 'busy' => false, 'lat' => 23.781, 'lng' => 90.417])
        ->and($body['drivers'][0])->not->toHaveKeys(['name', 'plate', 'id']);

    $text = json_encode($body);
    foreach (['Secret', 'Sohel', $one->phone, $two->phone, $driver->phone] as $private) {
        expect($text)->not->toContain($private);
    }
});

it('gives staff the same map with request ids, driver names and live rides', function () {
    onlineDriver('bike', 23.7810, 90.4170, ['name' => 'Sohel Rana']);
    $rider = passenger(50000, ['name' => 'Ayesha Siddiqua']);
    $requestId = api($rider)->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id');
    api($rider)->postJson('/api/v1/rides', rideBody())->assertCreated();

    $data = app(MapDataService::class)->adminData();

    expect($data['demand'][0]['request_ids'])->toBe([$requestId])
        ->and($data['drivers'][0])->toMatchArray(['name' => 'Sohel Rana'])
        ->and($data['rides'])->toHaveCount(1)->and($data['rides'][0])->toMatchArray(['status' => 'searching', 'passenger' => 'Ayesha Siddiqua', 'driver' => null]);

    // The data feed is for signed-in staff only.
    $this->getJson('/admin/live-map/data')->assertStatus(401);
    $this->actingAs(passenger(), 'web')->getJson('/admin/live-map/data')->assertStatus(401);
});

it('lets an admin hand a passenger request to a driver, who posts the route and the passenger is told', function () {
    [$driver, $car] = driver();
    $rider = passenger();
    $request = CommuteRequest::find(api($rider)->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id'));
    $service = app(DemandAssignmentService::class);

    $assignment = $service->assign($request, $driver, null, 'Fourteen students ask for this one');
    expect($assignment->status)->toBe('offered');
    api($driver)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'demand.assigned']);
    api($driver)->getJson('/api/v1/driver/assignments')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.note', 'Fourteen students ask for this one')->assertJsonPath('data.0.purpose', 'school')->assertJsonPath('data.0.arrive_by', '08:00');

    api($driver)->postJson('/api/v1/route-plans', planData($car, corridorRoute(['demand_assignment_id' => $assignment->id])))->assertCreated();

    $plan = RoutePlan::sole();
    expect($assignment->fresh())->status->toBe('fulfilled')->route_plan_id->toBe($plan->id);
    api($rider)->getJson('/api/v1/notifications')->assertJsonFragment(['type' => 'demand.served']);
    api($driver)->getJson('/api/v1/driver/assignments')->assertJsonCount(0, 'data');
});

it('keeps assignments to the right drivers and the right requests', function () {
    [$driver] = driver();
    [$other] = driver();
    [$hired] = driver('hired');
    $request = CommuteRequest::find(api(passenger())->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id'));
    $service = app(DemandAssignmentService::class);

    expect(fn () => $service->assign($request, $hired, null))->toThrow(ValidationException::class);
    expect(fn () => $service->assign($request, passenger(), null))->toThrow(ValidationException::class);

    $assignment = $service->assign($request, $driver, null);
    api($other)->postJson("/api/v1/driver/assignments/{$assignment->id}/decline")->assertStatus(422);
    api($driver)->postJson("/api/v1/driver/assignments/{$assignment->id}/decline")->assertOk()->assertJsonCount(0, 'data');
    expect($assignment->fresh()->status)->toBe('declined');

    // Offering it again reopens it; a closed request cannot be handed out.
    expect($service->assign($request, $driver, null)->status)->toBe('offered')->and(DemandAssignment::count())->toBe(1);
    $request->update(['status' => 'closed']);
    expect(fn () => $service->assign($request, $other, null))->toThrow(ValidationException::class);
});

it('shows the route map to every kind of user, and the post-a-route link only to those who can', function () {
    [$driver, $car] = driver();
    plan($driver, $car);
    $rider = passenger();
    api($rider)->postJson('/api/v1/commute-requests', pinnedRequest());

    foreach ([$rider, $driver, fleetOwner(), rentalOwner()] as $user) {
        web($user)->get('/app/map')->assertOk()->assertSee('Routes posted by drivers')->assertSee('What passengers ask for')->assertSee('rideme-map.js', false);
    }

    web($rider)->get('/app/map')->assertSee('canPost\u0022:false', false);
    web($driver)->get('/app/map')->assertSee('canPost\u0022:true', false);
    web($rider)->getJson('/app/live/map')->assertOk()->assertJsonCount(1, 'data.routes')->assertJsonCount(1, 'data.demand');
});

it('starts a route form from passenger demand, by map link or by an assignment from the admin', function () {
    [$driver] = driver();
    $query = http_build_query(['from_lat' => 23.7810, 'from_lng' => 90.4270, 'to_lat' => 23.7590, 'to_lng' => 90.3980, 'arrive_by' => '08:00', 'days' => '7,1,2']);

    web($driver)->get("/app/routes/create?{$query}")->assertOk()
        ->assertSee('Started from passenger demand')->assertSee('Badda Link Road → Tejgaon Satrasta, arrive by 08:00')
        ->assertSee('value="07:', false);                               // leaves in time to arrive by 08:00

    web($driver)->get('/app/routes/create')->assertOk()->assertDontSee('Started from passenger demand');

    $request = CommuteRequest::find(api(passenger())->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id'));
    $assignment = app(DemandAssignmentService::class)->assign($request, $driver, null);

    web($driver)->get('/app/demand')->assertOk()->assertSee('RideMe asks you to serve these routes')->assertSee('Post this route');
    web($driver)->get('/app/map')->assertSee('RideMe asks you to serve');
    web($driver)->get("/app/routes/create?assignment={$assignment->id}")->assertOk()
        ->assertSee('name="demand_assignment_id" value="'.$assignment->id.'"', false)->assertSee('Badda Link Road → Tejgaon Satrasta');

    // Someone else's assignment gives no prefill.
    web(driver()[0])->get("/app/routes/create?assignment={$assignment->id}")->assertOk()->assertDontSee('Started from passenger demand');
});

it('posts a pinned route request from the website with the fare in taka', function () {
    $rider = passenger();

    web($rider)->get('/app/commute')->assertOk()->assertSee('Ask for a daily route')->assertSee('Choose a known place');
    web($rider)->post('/app/commute', pinnedRequest(['max_fare' => 90, 'origin_label' => 'Home']))->assertSessionHas('success');

    $request = CommuteRequest::sole();
    expect($request)->purpose->toBe('school')->max_fare->toBe(9000)->origin_label->toBe('Home');
    web($rider)->get('/app/commute')->assertOk()->assertSee('Home → Near Tejgaon Satrasta')->assertSee('School');

    web($rider)->post('/app/commute', pinnedRequest(['destination_lat' => 23.7811, 'destination_lng' => 90.4271]))->assertSessionHasErrors('destination_lat');
});
