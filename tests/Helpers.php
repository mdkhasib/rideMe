<?php

use App\Contracts\MapsProvider;
use App\Models\Document;
use App\Models\DriverProfile;
use App\Models\Fleet;
use App\Models\OwnerProfile;
use App\Models\PickupPoint;
use App\Models\RentalListing;
use App\Models\RideOffer;
use App\Models\RidePricing;
use App\Models\RideRequest;
use App\Models\RoutePlan;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Services\RentalService;
use App\Services\RideDispatchService;
use App\Services\RoutePlanService;
use App\Services\WalletService;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\Sanctum;

/** Act as this user for the following API calls. */
function api(User $user)
{
    Sanctum::actingAs($user);

    return test();
}

function point(string $name): PickupPoint
{
    return PickupPoint::where('name', $name)->firstOrFail();
}

function fund(User $user, int $amount): User
{
    app(WalletService::class)->credit($user, $amount, 'topup');

    return $user;
}

function balance(User $user): int
{
    return app(WalletService::class)->balance($user);
}

function passenger(int $balance = 0, array $attributes = []): User
{
    $user = User::factory()->withRoles('passenger')->create($attributes);

    return $balance ? fund($user, $balance) : $user;
}

function document(Model $owner, string $type, string $status = 'approved', ?string $expiresOn = null): Document
{
    return $owner->documents()->create(['type' => $type, 'file_path' => "kyc/test/{$type}.pdf", 'status' => $status, 'expires_on' => $expiresOn]);
}

function vehicle(User $owner, string $category = 'car', ?Fleet $fleet = null, ?int $seats = null, string $status = 'approved'): Vehicle
{
    $cat = VehicleCategory::where('slug', $category)->firstOrFail();
    $seats ??= $cat->default_seats;

    $vehicle = Vehicle::create([
        'owner_user_id' => $owner->id, 'fleet_id' => $fleet?->id, 'vehicle_category_id' => $cat->id,
        'plate' => $cat->requires_licence ? 'DHAKA-'.fake()->unique()->numerify('######') : null,
        'model' => ucfirst($category).' model', 'seats' => $seats,
        'seat_labels' => $cat->seat_selection ? Vehicle::generateSeatLabels($seats) : null,
        'status' => $status,
    ]);
    document($vehicle, $cat->requires_licence ? 'registration' : 'ownership_proof');

    return $vehicle;
}

/** A verified driver with their own verified vehicle. @return array{0: User, 1: Vehicle} */
function driver(string $type = 'professional', string $category = 'car', array $attributes = []): array
{
    $user = User::factory()->withRoles('passenger', $type === 'hired' ? 'hired_driver' : 'driver')->create($attributes);
    $profile = DriverProfile::create(['user_id' => $user->id, 'driver_type' => $type, 'status' => 'approved']);
    document($profile, 'nid');
    document($profile, 'driving_licence');

    return [$user->fresh(), $type === 'hired' ? null : vehicle($user, $category)];
}

function fleetOwner(): User
{
    $user = User::factory()->withRoles('passenger', 'fleet_owner')->create();
    OwnerProfile::create(['user_id' => $user->id, 'type' => 'fleet', 'status' => 'approved']);
    Fleet::create(['owner_user_id' => $user->id, 'name' => 'Test Fleet']);

    return $user->fresh();
}

function rentalOwner(): User
{
    $user = User::factory()->withRoles('passenger', 'rental_owner')->create();
    OwnerProfile::create(['user_id' => $user->id, 'type' => 'rental', 'status' => 'approved']);

    return $user->fresh();
}

/** Default: Bashundhara -> Gulshan 2 -> Gulshan 1, every day at 09:00, 3 seats, 100 taka a seat. */
function planData(Vehicle $vehicle, array $overrides = []): array
{
    return $overrides + [
        'vehicle_id' => $vehicle->id,
        'service_type' => 'commute',
        'stops' => [
            ['pickup_point_id' => point('Bashundhara Gate')->id],
            ['pickup_point_id' => point('Gulshan 2 Circle')->id, 'offset_minutes' => 20],
            ['pickup_point_id' => point('Gulshan 1 Circle')->id, 'offset_minutes' => 30],
        ],
        'days_of_week' => [1, 2, 3, 4, 5, 6, 7],
        'departure_time' => '09:00',
        'seats_offered' => 3,
        'fare_per_seat' => 10000,
    ];
}

function plan(User $owner, Vehicle $vehicle, array $overrides = []): RoutePlan
{
    return app(RoutePlanService::class)->create($owner->fresh(), planData($vehicle, $overrides));
}

/** The plan's trip today (tests start on Monday 2026-11-16 at 06:00). */
function tripOf(RoutePlan $plan, ?string $date = null): Trip
{
    return $plan->trips()->whereDate('date', $date ?? today())->firstOrFail();
}

function stopIds(RoutePlan $plan): array
{
    return $plan->stops()->pluck('id')->all();
}

function listing(User $owner, string $category = 'car', array $overrides = []): RentalListing
{
    $defaults = [
        'car' => ['price_per_hour' => 30000, 'price_per_day' => 300000, 'deposit' => 500000, 'mode' => 'both'],
        'bike' => ['price_per_hour' => 8000, 'price_per_day' => 60000, 'deposit' => 100000, 'mode' => 'both'],
        'cycle' => ['price_per_hour' => 2000, 'price_per_day' => 10000, 'deposit' => 20000, 'mode' => 'self_drive'],
    ][$category];

    return app(RentalService::class)->createListing($owner, $overrides + $defaults + [
        'vehicle_id' => vehicle($owner, $category)->id,
        'city_id' => point('Gulshan 1 Circle')->area->city_id,
        'pickup_address' => 'House 1, Road 1, Gulshan',
    ]);
}

/** Browse the website signed in as this user. */
function web(User $user)
{
    return test()->actingAs($user, 'web');
}

/** The body of a ride request: Gulshan 1 to Banani by bike, paid from the wallet. */
function rideBody(array $overrides = []): array
{
    return $overrides + [
        'vehicle_category_id' => VehicleCategory::where('slug', 'bike')->value('id'),
        'pickup_lat' => 23.7806, 'pickup_lng' => 90.4167, 'pickup_label' => 'Gulshan 1 Circle',
        'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066, 'dropoff_label' => 'Banani Road 11',
        'payment_method' => 'wallet',
    ];
}

/** A verified driver, online with a vehicle of this type at a spot on the map. */
function onlineDriver(string $category = 'bike', float $lat = 23.7810, float $lng = 90.4170, array $attributes = []): User
{
    [$user, $vehicle] = driver($category === 'bike' ? 'biker' : 'professional', $category, $attributes);
    app(RideDispatchService::class)->goOnline($user, $vehicle->id, $lat, $lng);

    return $user->fresh();
}

/** The upfront fare the pricing rules give for the standard test ride. */
function expectedFare(string $category = 'bike', float $surge = 1): int
{
    $km = round(app(MapsProvider::class)->distanceKm(23.7806, 90.4167, 23.7937, 90.4066), 2);
    $pricing = RidePricing::where('vehicle_category_id', VehicleCategory::where('slug', $category)->value('id'))->first();

    return max($pricing->minimum_fare, (int) (round(($pricing->base_fare + $pricing->per_km * $km) * $surge / 100) * 100));
}

/** Passenger asks for a ride through the API and the first driver offered accepts it. */
function acceptedRide(User $rider, User $driver, array $body = []): RideRequest
{
    $id = api($rider)->postJson('/api/v1/rides', rideBody($body))->assertCreated()->json('data.id');
    $offer = RideOffer::where('ride_request_id', $id)->where('driver_id', $driver->id)->firstOrFail();
    api($driver)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk();

    return RideRequest::findOrFail($id);
}

/** A route request pinned on the map: Badda to Tejgaon for school, arriving by 08:00. */
function pinnedRequest(array $overrides = []): array
{
    return $overrides + [
        'purpose' => 'school',
        'origin_lat' => 23.7810, 'origin_lng' => 90.4270,
        'destination_lat' => 23.7590, 'destination_lng' => 90.3980,
        'arrive_by' => '08:00', 'days_of_week' => [7, 1, 2, 3, 4], 'max_fare' => 8000,
    ];
}
