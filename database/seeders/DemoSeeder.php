<?php

namespace Database\Seeders;

use App\Actions\Commute\CreateCommuteRequest;
use App\Models\CommuteRequest;
use App\Models\DriverProfile;
use App\Models\Fleet;
use App\Models\OwnerProfile;
use App\Models\PickupPoint;
use App\Models\SosAlert;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Services\BookingService;
use App\Services\DemandAssignmentService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\RideDispatchService;
use App\Services\RoutePlanService;
use App\Services\SubscriptionService;
use App\Services\WalletService;
use Illuminate\Database\Seeder;

/**
 * Sample people, routes, bookings and rentals for looking around a development copy.
 * Run with: php artisan db:seed --class=DemoSeeder   (not part of the default seed, never for production)
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || ! config('rideme.demo_password')) {
            $this->command?->error('Demo data needs DEMO_PASSWORD in .env and never loads in production.');

            return;
        }

        if (User::where('phone', '+8801700000010')->exists()) {
            $this->command?->warn('Demo data is already loaded.');

            return;
        }

        $point = fn (string $name) => PickupPoint::where('name', $name)->firstOrFail();
        $plans = app(RoutePlanService::class);
        $everyDay = [1, 2, 3, 4, 5, 6, 7];

        // Independent driver with a car on a commute route, offering weekly and monthly plans.
        $karim = $this->driver('+8801700000010', 'Karim Uddin', 'male', 'professional');
        $commute = $plans->create($karim, [
            'vehicle_id' => $this->vehicle($karim, 'car', 'Toyota Axio')->id, 'service_type' => 'commute',
            'stops' => [
                ['pickup_point_id' => $point('Bashundhara Gate')->id],
                ['pickup_point_id' => $point('Gulshan 2 Circle')->id, 'offset_minutes' => 20],
                ['pickup_point_id' => $point('Gulshan 1 Circle')->id, 'offset_minutes' => 30],
            ],
            'days_of_week' => [1, 2, 3, 4, 5], 'departure_time' => '08:30', 'seats_offered' => 3, 'fare_per_seat' => 10000,
            'weekly_price' => 45000, 'monthly_price' => 160000, 'yearly_price' => 1800000,
        ]);

        // Office-going owner sharing costs, and a biker.
        $nadia = $this->driver('+8801700000011', 'Nadia Rahman', 'female', 'office_owner');
        $plans->create($nadia, [
            'vehicle_id' => $this->vehicle($nadia, 'car', 'Honda Vezel')->id, 'service_type' => 'commute',
            'stops' => [['pickup_point_id' => $point('Mohammadpur Bus Stand')->id], ['pickup_point_id' => $point('Tejgaon Satrasta')->id, 'offset_minutes' => 25]],
            'days_of_week' => [1, 2, 3, 4, 5], 'departure_time' => '08:45', 'seats_offered' => 2, 'fare_per_seat' => 5000, 'women_only' => true,
        ]);
        $biker = $this->driver('+8801700000012', 'Sohel Rana', 'male', 'biker');
        $plans->create($biker, [
            'vehicle_id' => $this->vehicle($biker, 'bike', 'Yamaha FZ')->id, 'service_type' => 'commute',
            'stops' => [['pickup_point_id' => $point('Mirpur 10 Circle')->id], ['pickup_point_id' => $point('Banani Road 11')->id, 'offset_minutes' => 30]],
            'days_of_week' => $everyDay, 'departure_time' => '19:00', 'seats_offered' => 1, 'fare_per_seat' => 4000,
        ]);

        // Fleet owner with a city bus and an intercity bus, each driven by a hired driver.
        $owner = $this->person('+8801700000020', 'Rahim Transport', 'male', ['fleet_owner']);
        $this->approvedOwner($owner, 'fleet', 'Rahim Transport');
        $fleet = Fleet::create(['owner_user_id' => $owner->id, 'name' => 'Rahim Transport']);
        $hired = [$this->driver('+8801700000021', 'Jamal Mia', 'male', 'hired'), $this->driver('+8801700000022', 'Babul Hossain', 'male', 'hired')];
        foreach ($hired as $driver) {
            $fleet->drivers()->create(['user_id' => $driver->id]);
        }
        $cityBus = $plans->create($owner->fresh(), [
            'vehicle_id' => $this->vehicle($owner, 'bus', 'Hino AK1J', $fleet)->id, 'driver_user_id' => $hired[0]->id, 'service_type' => 'bus',
            'stops' => [
                ['pickup_point_id' => $point('Mirpur 10 Circle')->id],
                ['pickup_point_id' => $point('Tejgaon Satrasta')->id, 'offset_minutes' => 30],
                ['pickup_point_id' => $point('Gulshan 1 Circle')->id, 'offset_minutes' => 50],
            ],
            'days_of_week' => $everyDay, 'departure_time' => '08:00', 'seats_offered' => 40, 'fare_per_seat' => 3000, 'monthly_price' => 70000,
        ]);
        $intercity = $plans->create($owner->fresh(), [
            'vehicle_id' => $this->vehicle($owner, 'bus', 'Hyundai Universe', $fleet)->id, 'driver_user_id' => $hired[1]->id, 'service_type' => 'intercity',
            'stops' => [
                ['pickup_point_id' => $point('Sayedabad Bus Terminal')->id],
                ['pickup_point_id' => $point('Kandirpar Circle')->id, 'offset_minutes' => 150],
                ['pickup_point_id' => $point('GEC Circle')->id, 'offset_minutes' => 330],
            ],
            'days_of_week' => $everyDay, 'departure_time' => '22:30', 'seats_offered' => 40, 'fare_per_seat' => 80000,
            'luggage_kg_included' => 15, 'extra_luggage_fee_per_kg' => 1500,
        ]);

        // Rental owner with a car, a bike and a cycle.
        $rental = $this->person('+8801700000030', 'Farhana Akter', 'female', ['rental_owner']);
        $this->approvedOwner($rental, 'rental');
        $rentals = app(RentalService::class);
        $dhaka = $point('Gulshan 1 Circle')->area->city_id;
        $carListing = $rentals->createListing($rental, ['vehicle_id' => $this->vehicle($rental, 'car', 'Toyota Premio')->id, 'city_id' => $dhaka, 'mode' => 'both', 'price_per_hour' => 30000, 'price_per_day' => 300000, 'deposit' => 500000, 'pickup_address' => 'Road 11, Banani']);
        $rentals->createListing($rental, ['vehicle_id' => $this->vehicle($rental, 'bike', 'Honda CB Hornet')->id, 'city_id' => $dhaka, 'mode' => 'both', 'price_per_hour' => 8000, 'price_per_day' => 60000, 'deposit' => 100000, 'pickup_address' => 'Road 11, Banani']);
        $rentals->createListing($rental, ['vehicle_id' => $this->vehicle($rental, 'cycle', 'Phoenix 26')->id, 'city_id' => $dhaka, 'mode' => 'self_drive', 'price_per_hour' => 2000, 'price_per_day' => 10000, 'deposit' => 20000, 'pickup_address' => 'Road 11, Banani']);

        // Passengers with money, bookings, a plan, commute requests and a rental request.
        $wallets = app(WalletService::class);
        $bookings = app(BookingService::class);
        $passengers = [];
        foreach ([['+8801700000001', 'Ayesha Siddiqua', 'female'], ['+8801700000002', 'Tanvir Ahmed', 'male'], ['+8801700000003', 'Mehedi Hasan', 'male']] as [$phone, $name, $gender]) {
            $user = $this->person($phone, $name, $gender);
            $user->update(['emergency_contact_name' => 'Family', 'emergency_contact_phone' => '+8801800000000']);
            $wallets->credit($user, 1500000, 'topup', null, 'Demo money');
            $passengers[] = $user;
        }

        $firstTrip = fn ($plan) => $plan->trips()->where('departure_at', '>', now())->orderBy('departure_at')->first();
        $ends = fn ($plan) => [$plan->stops->first()->id, $plan->stops->last()->id];

        $bookings->book($passengers[0], $firstTrip($commute), ...$ends($commute));
        $bookings->book($passengers[1], $firstTrip($commute), ...[...$ends($commute), 1, [], 'cash']);
        $bookings->book($passengers[1], $firstTrip($cityBus), ...[...$ends($cityBus), 2, ['A1', 'A2']]);
        $bookings->book($passengers[2], $firstTrip($intercity), ...[...$ends($intercity), 1, ['B3'], 'wallet', 25]);
        app(SubscriptionService::class)->subscribe($passengers[2], $commute->fresh('stops'), 'monthly', ...[...$ends($commute), today()->addDays(3)->toDateString()]);
        $rentals->request($passengers[0], $carListing, 'with_driver', now()->addDays(2)->setTime(10, 0)->toDateTimeString(), now()->addDays(2)->setTime(16, 0)->toDateTimeString());

        foreach ($passengers as $i => $user) {
            CommuteRequest::create([
                'user_id' => $user->id, 'origin_area_id' => $point('Badda Link Road')->area_id, 'destination_area_id' => $point('Banani Road 11')->area_id,
                'arrive_by' => $i < 2 ? '09:00' : '10:00', 'days_of_week' => [1, 2, 3, 4, 5], 'max_fare' => 9000,
            ]);
        }

        // Route requests pinned on the map: school, university and office groups for drivers and admin to see.
        $commute = app(CreateCommuteRequest::class);
        $pinned = [];
        foreach ([
            [[0, 1, 2], 'school', [23.7810, 90.4270], [23.7590, 90.3980], '08:00', [7, 1, 2, 3, 4]],
            [[0, 1], 'university', [23.8069, 90.3687], [23.8130, 90.4250], '08:30', [7, 1, 2, 3, 4]],
            [[2], 'office', [23.7577, 90.3618], [23.7937, 90.4066], '09:00', [1, 2, 3, 4, 5]],
        ] as [$riders, $purpose, $from, $to, $arriveBy, $days]) {
            foreach ($riders as $who) {
                $pinned[] = $commute->handle($passengers[$who], [
                    'purpose' => $purpose, 'origin_lat' => $from[0], 'origin_lng' => $from[1], 'destination_lat' => $to[0], 'destination_lng' => $to[1],
                    'arrive_by' => $arriveBy, 'days_of_week' => $days, 'max_fare' => 9000,
                ]);
            }
        }
        // The admin has already asked Karim to serve the school route.
        app(DemandAssignmentService::class)->assign($pinned[0], $karim, null, 'Three students ask for this route every morning.');

        // On-demand rides: drivers who stay online by themselves (see rideme:simulate-drivers), one finished ride and one on the road.
        $ride = app(RideDispatchService::class);
        $ghosts = [];
        foreach ([
            ['+8801700000051', 'Demo Rider 1', 'biker', 'bike', 23.7800, 90.4190],
            ['+8801700000052', 'Demo Rider 2', 'biker', 'bike', 23.7870, 90.4120],
            ['+8801700000053', 'Demo Rider 3', 'biker', 'bike', 23.7760, 90.4260],
            ['+8801700000054', 'Demo Car 1', 'professional', 'car', 23.7830, 90.4150],
            ['+8801700000055', 'Demo Car 2', 'professional', 'car', 23.7950, 90.4080],
        ] as [$phone, $name, $type, $category, $lat, $lng]) {
            $user = $this->driver($phone, $name, 'male', $type);
            $ride->goOnline($user, $this->vehicle($user, $category, 'Demo '.$category)->id, $lat, $lng);
            $ghosts[$phone] = $user;
        }

        $carId = VehicleCategory::where('slug', 'car')->value('id');
        $bikeId = VehicleCategory::where('slug', 'bike')->value('id');
        $finished = $ride->request($passengers[2], [
            'vehicle_category_id' => $carId, 'pickup_lat' => 23.7947, 'pickup_lng' => 90.4144, 'pickup_label' => 'Gulshan 2 Circle',
            'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066, 'dropoff_label' => 'Banani Road 11', 'payment_method' => 'wallet',
        ]);
        $car = $ghosts['+8801700000055'];
        $ride->accept($car, $finished->offers()->where('driver_id', $car->id)->firstOrFail());
        $ride->arrive($car, $finished->refresh());
        $ride->start($car, $finished->refresh(), $finished->start_code);
        $ride->complete($car, $finished->refresh());

        $onTheRoad = $ride->request($passengers[1], [
            'vehicle_category_id' => $bikeId, 'pickup_lat' => 23.7806, 'pickup_lng' => 90.4167, 'pickup_label' => 'Gulshan 1 Circle',
            'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066, 'dropoff_label' => 'Banani Road 11', 'payment_method' => 'cash',
        ]);
        $bike = $ghosts['+8801700000051'];
        $ride->accept($bike, $onTheRoad->offers()->where('driver_id', $bike->id)->firstOrFail());

        // Things waiting for an admin: a driver application, a vehicle, a payout and an emergency alert.
        $applicant = $this->person('+8801700000040', 'Rubel Islam', 'male');
        $profile = DriverProfile::create(['user_id' => $applicant->id, 'driver_type' => 'professional']);
        foreach (['nid', 'driving_licence'] as $type) {
            $profile->documents()->create(['type' => $type, 'number' => 'DEMO-'.$type, 'file_path' => 'kyc/demo/'.$type.'.pdf']);
        }
        $this->vehicle($applicant, 'car', 'Nissan X-Trail', null, 'pending');
        $wallets->credit($karim, 250000, 'trip_earning', null, 'Demo earnings');
        app(PaymentService::class)->requestPayout($karim, 200000, 'bkash', '01700000010');
        SosAlert::create(['user_id' => $passengers[0]->id, 'lat' => 23.7806, 'lng' => 90.4167, 'note' => 'Demo alert']);
    }

    private function person(string $phone, string $name, string $gender, array $roles = []): User
    {
        $user = User::create(['phone' => $phone, 'name' => $name, 'gender' => $gender]);
        $user->forceFill(['phone_verified_at' => now(), 'password' => config('rideme.demo_password')])->save();
        $user->assignRole(['passenger', ...$roles]);

        return $user;
    }

    private function driver(string $phone, string $name, string $gender, string $type): User
    {
        $user = $this->person($phone, $name, $gender, [$type === 'hired' ? 'hired_driver' : 'driver']);
        $profile = DriverProfile::create(['user_id' => $user->id, 'driver_type' => $type, 'status' => 'approved', 'reviewed_at' => now()]);
        foreach (['nid', 'driving_licence'] as $doc) {
            $profile->documents()->create(['type' => $doc, 'number' => 'DEMO', 'file_path' => "kyc/demo/{$doc}.pdf", 'status' => 'approved', 'expires_on' => $doc === 'driving_licence' ? today()->addYears(3) : null]);
        }

        return $user->fresh();
    }

    private function approvedOwner(User $user, string $type, ?string $business = null): void
    {
        $profile = OwnerProfile::create(['user_id' => $user->id, 'type' => $type, 'business_name' => $business, 'status' => 'approved', 'reviewed_at' => now()]);
        $profile->documents()->create(['type' => 'nid', 'number' => 'DEMO', 'file_path' => 'kyc/demo/nid.pdf', 'status' => 'approved']);
    }

    private function vehicle(User $owner, string $category, string $model, ?Fleet $fleet = null, string $status = 'approved'): Vehicle
    {
        static $plate = 1000;
        $cat = VehicleCategory::where('slug', $category)->firstOrFail();

        $vehicle = Vehicle::create([
            'owner_user_id' => $owner->id, 'fleet_id' => $fleet?->id, 'vehicle_category_id' => $cat->id, 'model' => $model,
            'plate' => $cat->requires_licence ? 'DHAKA-METRO-'.(++$plate) : null, 'seats' => $cat->default_seats,
            'seat_labels' => $cat->seat_selection ? Vehicle::generateSeatLabels($cat->default_seats) : null, 'status' => $status,
        ]);
        $vehicle->documents()->create([
            'type' => $cat->requires_licence ? 'registration' : 'ownership_proof', 'file_path' => 'kyc/demo/vehicle.pdf',
            'status' => $status === 'approved' ? 'approved' : 'pending',
        ]);

        return $vehicle;
    }
}
