<?php

use App\Filament\Pages\LiveMap;
use App\Filament\Resources\CommuteRequests\Pages\ListCommuteRequests;
use App\Filament\Resources\DemandAssignments\DemandAssignmentResource;
use App\Filament\Resources\DriverPresences\DriverPresenceResource;
use App\Filament\Resources\RidePricings\Pages\EditRidePricing;
use App\Filament\Resources\RidePricings\RidePricingResource;
use App\Filament\Resources\RideRequests\Pages\ListRideRequests;
use App\Filament\Resources\RideRequests\RideRequestResource;
use App\Filament\Resources\RoutePlans\Pages\ListRoutePlans;
use App\Filament\Resources\Trips\Pages\ListTrips;
use App\Filament\Widgets\OperationsOverview;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CommuteRequest;
use App\Models\DemandAssignment;
use App\Models\RidePricing;
use App\Models\RideRequest;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Services\BookingService;
use App\Services\DemandAssignmentService;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Sign in to the admin panel with this role. */
function staff(string $role = 'super_admin'): Admin
{
    $admin = Admin::factory()->create();
    $admin->assignRole($role);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    test()->actingAs($admin, 'admin');

    return $admin;
}

// ---- The website: passenger ----------------------------------------------

it('opens the booking page and sends a passenger with a ride in progress to it', function () {
    $rider = passenger(50000);

    web($rider)->get('/app/ride')->assertOk()->assertSee('Where to?')->assertSee('Choose a known place')->assertSee('rideme-map.js', false);
    web($rider)->get('/app/ride-history')->assertOk()->assertSee('No on-demand rides yet');
    web($rider)->get('/app')->assertOk()->assertSee('Book a ride now');

    onlineDriver();
    web($rider)->post('/app/ride', rideBody())->assertRedirect();
    $ride = RideRequest::sole();

    web($rider)->get('/app/ride')->assertRedirect("/app/ride/{$ride->id}");
    web($rider)->get('/app')->assertSee('You have a ride in progress');
    web($rider)->get("/app/ride/{$ride->id}")->assertOk()->assertSee('Finding your driver')->assertSee('Cancel ride');
    web(passenger())->get("/app/ride/{$ride->id}")->assertForbidden();
});

it('shows the booking form errors on the page', function () {
    web(passenger(50000))->from('/app/ride')->post('/app/ride', rideBody(['dropoff_lat' => 23.7806, 'dropoff_lng' => 90.4167]))
        ->assertRedirect('/app/ride')->assertSessionHasErrors('dropoff');
    web(passenger(50000))->from('/app/ride')->post('/app/ride', ['payment_method' => 'wallet'])->assertSessionHasErrors(['pickup_lat', 'dropoff_lat', 'vehicle_category_id']);

    web(passenger(50000))->postJson('/app/live/rides/estimate', ['pickup_lat' => 23.78, 'pickup_lng' => 90.41, 'dropoff_lat' => 23.79, 'dropoff_lng' => 90.4])
        ->assertOk()->assertJsonCount(2, 'data');
    web(passenger())->postJson('/app/live/rides/estimate', ['pickup_lat' => 23.78])->assertStatus(422);
});

it('runs a whole ride through the website: book, driver accepts, arrives, starts, completes, rate', function () {
    $driver = onlineDriver();
    $rider = passenger(50000, ['name' => 'Ayesha Siddiqua']);

    web($rider)->post('/app/ride', rideBody())->assertRedirect();
    $ride = RideRequest::sole();
    $offer = $ride->offers()->sole();

    web($driver)->get('/app/driver/console')->assertOk();
    web($driver)->getJson('/app/live/driver/state')->assertOk()->assertJsonPath('data.offers.0.id', $offer->id)->assertJsonPath('data.offers.0.pickup.label', 'Gulshan 1 Circle');
    web($driver)->postJson("/app/live/driver/offers/{$offer->id}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

    web($rider)->getJson("/app/live/rides/{$ride->id}")->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.start_code', $ride->start_code)->assertJsonPath('data.driver.id', $driver->id);
    web($rider)->get("/app/ride/{$ride->id}")->assertOk()->assertSee($driver->name);

    web($driver)->postJson("/app/live/driver/rides/{$ride->id}/arrive")->assertOk();
    web($driver)->postJson("/app/live/driver/rides/{$ride->id}/start", ['code' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('code');
    web($driver)->postJson("/app/live/driver/rides/{$ride->id}/start", ['code' => $ride->start_code])->assertOk()->assertJsonPath('data.status', 'in_progress');
    web($driver)->postJson('/app/live/driver/location', ['lat' => 23.785, 'lng' => 90.41])->assertOk()->assertJsonPath('data.ride.status', 'in_progress');
    web($driver)->postJson("/app/live/driver/rides/{$ride->id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');

    web($rider)->postJson("/app/live/rides/{$ride->id}/rating", ['stars' => 5, 'comment' => 'Quick'])->assertCreated();
    web($rider)->get('/app/ride-history')->assertOk()->assertSee('Gulshan 1 Circle → Banani Road 11')->assertSee('completed');
    web($driver)->get('/app/driver/console')->assertOk()->assertSee('Recent rides')->assertSee('Gulshan 1 Circle → Banani Road 11');
    web($rider)->get('/app/ride')->assertOk()->assertDontSee('Cancel ride');   // free to book again
});

it('lets a passenger cancel a searching ride from the website', function () {
    $rider = passenger(50000);
    web($rider)->post('/app/ride', rideBody())->assertRedirect();
    $ride = RideRequest::sole();

    web(passenger())->postJson("/app/live/rides/{$ride->id}/cancel")->assertStatus(422);   // not their ride
    web($rider)->postJson("/app/live/rides/{$ride->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(balance($rider))->toBe(50000);
});

// ---- The website: driver -------------------------------------------------

it('shows the driver console only to independent drivers, with what they need to start', function () {
    [$driver] = driver('biker', 'bike');
    web($driver)->get('/app/driver/console')->assertOk()->assertSee('Go online')->assertSee('driverConsole', false);
    web($driver)->get('/app')->assertOk()->assertSee('Driver console');

    // A driver with no verified vehicle of a rideable type is asked to add one.
    $noVehicle = User::factory()->withRoles('passenger', 'driver')->create();
    $noVehicle->driverProfile()->create(['driver_type' => 'professional', 'status' => 'approved']);
    web($noVehicle)->get('/app/driver/console')->assertOk()->assertSee('Add a verified bike or car');

    foreach ([passenger(), fleetOwner(), driver('hired')[0]] as $other) {
        web($other)->get('/app/driver/console')->assertForbidden();
        web($other)->getJson('/app/live/driver/state')->assertForbidden();
    }
});

it('shows a driver in the middle of a ride on the dashboard', function () {
    $driver = onlineDriver();
    acceptedRide(passenger(50000), $driver);

    web($driver)->get('/app')->assertOk()->assertSee('You are driving a ride');
    web($driver)->get('/app/driver/console')->assertOk()->assertSee('I have arrived at the pickup');
});

// ---- The admin panel -----------------------------------------------------

it('opens every on-demand admin screen and the live map', function () {
    onlineDriver();
    $rider = passenger(50000);
    api($rider)->postJson('/api/v1/rides', rideBody());
    api($rider)->postJson('/api/v1/commute-requests', pinnedRequest());
    app(DemandAssignmentService::class)->assign(CommuteRequest::sole(), driver()[0], null);
    staff();

    foreach ([RideRequestResource::class, DriverPresenceResource::class, DemandAssignmentResource::class, RidePricingResource::class] as $resource) {
        $this->get($resource::getUrl('index'))->assertOk();
    }
    $this->get(RidePricingResource::getUrl('create'))->assertOk();
    $this->get(LiveMap::getUrl())->assertOk()->assertSee('Drivers online')->assertSee('Open route requests');
    $this->getJson(route('admin.live-map.data'))->assertOk()->assertJsonCount(1, 'rides')->assertJsonCount(1, 'drivers')->assertJsonPath('demand.0.people', 1);
    $this->get('/admin')->assertOk();
    Livewire::test(OperationsOverview::class)->assertSee('Drivers online')->assertSee('On-demand rides today')->assertSee('Open route requests');
});

it('limits the on-demand screens to the right staff', function () {
    staff('finance');
    $this->get(RidePricingResource::getUrl('index'))->assertOk();
    $this->get(RideRequestResource::getUrl('index'))->assertForbidden();
    $this->get(LiveMap::getUrl())->assertForbidden();
    $this->getJson(route('admin.live-map.data'))->assertForbidden();

    staff('support');
    $this->get(RideRequestResource::getUrl('index'))->assertOk();
    $this->get(LiveMap::getUrl())->assertOk();
    $this->get(RidePricingResource::getUrl('index'))->assertForbidden();

    staff('verifier');
    $this->get(LiveMap::getUrl())->assertForbidden();
});

it('lets finance change the on-demand prices and surge', function () {
    staff('finance');
    $bike = RidePricing::where('vehicle_category_id', VehicleCategory::where('slug', 'bike')->value('id'))->first();

    Livewire::test(EditRidePricing::class, ['record' => $bike->getRouteKey()])
        ->fillForm(['surge_multiplier' => 1.4, 'per_km' => 1500, 'search_radius_km' => 8])->call('save')->assertHasNoFormErrors();

    expect($bike->fresh())->surge_multiplier->toBe(1.4)->per_km->toBe(1500)->search_radius_km->toBe(8.0);

    // Riders see the new fare at once.
    $quote = api(passenger())->postJson('/api/v1/rides/estimate', ['pickup_lat' => 23.7806, 'pickup_lng' => 90.4167, 'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066])->json('data');
    expect(collect($quote)->firstWhere('category', 'bike')['surge_multiplier'])->toBe(1.4);
});

it('lets staff put a driver on a waiting ride or cancel it from the ride list', function () {
    $rider = passenger(50000);
    $id = api($rider)->postJson('/api/v1/rides', rideBody())->json('data.id');
    $driver = onlineDriver('bike', 23.7900, 90.4250);
    $ride = RideRequest::find($id);
    staff('operations');

    Livewire::test(ListRideRequests::class)->callTableAction('assign', $ride, ['driver_id' => $driver->id]);
    expect($ride->fresh())->status->toBe('accepted')->driver_id->toBe($driver->id);

    Livewire::test(ListRideRequests::class)->callTableAction('cancel', $ride, ['reason' => 'Passenger called support']);
    expect($ride->fresh())->status->toBe('cancelled')->and(balance($rider))->toBe(50000);
    AuditLog::where('action', 'ride.cancelled')->sole();
});

it('lets staff hand a route request to a driver, close it, and pause or cancel routes and trips', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(50000);
    app(BookingService::class)->book($rider, tripOf($plan), stopIds($plan)[0], stopIds($plan)[2]);
    $request = CommuteRequest::find(api(passenger())->postJson('/api/v1/commute-requests', pinnedRequest())->json('data.id'));
    $other = CommuteRequest::find(api(passenger())->postJson('/api/v1/commute-requests', pinnedRequest(['purpose' => 'office']))->json('data.id'));
    staff('operations');

    Livewire::test(ListCommuteRequests::class)->callTableAction('assign', $request, ['driver_id' => $driver->id, 'note' => 'Please serve this']);
    expect(DemandAssignment::sole())->driver_user_id->toBe($driver->id)->note->toBe('Please serve this');
    Livewire::test(ListCommuteRequests::class)->callTableAction('close', $other);
    expect($other->fresh()->status)->toBe('closed');

    Livewire::test(ListRoutePlans::class)->callTableAction('pause', $plan);
    expect($plan->fresh()->status)->toBe('paused');
    Livewire::test(ListRoutePlans::class)->callTableAction('resume', $plan);
    expect($plan->fresh()->status)->toBe('active');

    $trip = tripOf($plan);
    Livewire::test(ListTrips::class)->callTableAction('cancel', $trip, ['reason' => 'Road closed']);
    expect($trip->fresh()->status)->toBe('cancelled')->and(balance($rider))->toBe(50000);
});
