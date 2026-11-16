<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\FareRule;
use App\Models\PickupPoint;
use App\Models\RidePricing;
use App\Models\VehicleCategory;
use App\Models\VehicleClass;
use Illuminate\Database\Seeder;

/**
 * Starting reference data: vehicle types, places, fare limits and commission.
 * All amounts are paisa. Admins change these in the panel; the numbers here are placeholders
 * to be replaced with real limits before launch.
 */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        // slug => [name, default seats, requires licence, carries passengers, seat selection, classes]
        $categories = [
            'car' => ['Car', 4, true, true, false, ['sedan' => 'Sedan', 'suv' => 'SUV']],
            'bike' => ['Motorbike', 1, true, true, false, []],
            'microbus' => ['Microbus', 10, true, true, true, ['ac' => 'AC', 'non_ac' => 'Non-AC']],
            'bus' => ['Bus', 40, true, true, true, ['ac' => 'AC', 'non_ac' => 'Non-AC']],
            'cycle' => ['Bicycle', 0, false, false, false, ['gear' => 'Gear', 'non_gear' => 'Non-gear']],
        ];

        foreach ($categories as $slug => [$name, $seats, $licence, $passengers, $selection, $classes]) {
            $category = VehicleCategory::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'default_seats' => $seats, 'requires_licence' => $licence,
                'carries_passengers' => $passengers, 'seat_selection' => $selection,
            ]);
            foreach ($classes as $classSlug => $className) {
                VehicleClass::updateOrCreate(['vehicle_category_id' => $category->id, 'slug' => $classSlug], ['name' => $className]);
            }
        }

        // [category, service, driver type, min per km, max per km]
        $seatFares = [
            ['car', 'commute', null, 500, 2500],
            ['car', 'commute', 'office_owner', 300, 1500], // cost-sharing cap
            ['car', 'intercity', null, 400, 2000],
            ['bike', 'commute', null, 300, 1500],
            ['bike', 'commute', 'biker', 200, 1000],       // cost-sharing cap
            ['bike', 'intercity', null, 200, 1000],
            ['microbus', 'commute', null, 250, 1200],
            ['microbus', 'bus', null, 150, 800],
            ['microbus', 'intercity', null, 150, 800],
            ['bus', 'bus', null, 100, 500],
            ['bus', 'intercity', null, 100, 500],
        ];
        foreach ($seatFares as [$slug, $service, $driverType, $min, $max]) {
            FareRule::firstOrCreate(
                ['vehicle_category_id' => VehicleCategory::where('slug', $slug)->value('id'), 'service_type' => $service, 'driver_type' => $driverType],
                ['min_per_km' => $min, 'max_per_km' => $max, 'effective_from' => '2026-01-01'],
            );
        }

        // [category, min/hour, max/hour, min/day, max/day]
        foreach ([['car', 20000, 100000, 150000, 800000], ['bike', 5000, 30000, 30000, 200000], ['microbus', 30000, 150000, 250000, 1200000], ['cycle', 1000, 10000, 5000, 50000]] as [$slug, $minH, $maxH, $minD, $maxD]) {
            FareRule::firstOrCreate(
                ['vehicle_category_id' => VehicleCategory::where('slug', $slug)->value('id'), 'service_type' => 'rental', 'driver_type' => null],
                ['min_per_hour' => $minH, 'max_per_hour' => $maxH, 'min_per_day' => $minD, 'max_per_day' => $maxD, 'effective_from' => '2026-01-01'],
            );
        }

        foreach (['commute' => 10, 'bus' => 8, 'intercity' => 8, 'rental' => 12, 'ondemand' => 12] as $service => $percent) {
            CommissionRule::firstOrCreate(['service_type' => $service], ['percent' => $percent]);
        }

        // On-demand ride prices, all in paisa: [category, base, per km, minimum, cancellation fee].
        foreach ([['bike', 3000, 1200, 5000, 2000], ['car', 6000, 2800, 10000, 5000]] as [$slug, $base, $perKm, $minimum, $cancellation]) {
            RidePricing::firstOrCreate(
                ['vehicle_category_id' => VehicleCategory::where('slug', $slug)->value('id')],
                ['base_fare' => $base, 'per_km' => $perKm, 'minimum_fare' => $minimum, 'cancellation_fee' => $cancellation],
            );
        }

        // city => area => [pickup point => [lat, lng]]
        $places = [
            'Dhaka' => [
                'Bashundhara' => ['Bashundhara Gate' => [23.8130, 90.4250], 'Jamuna Future Park' => [23.8136, 90.4244]],
                'Badda' => ['Badda Link Road' => [23.7806, 90.4265]],
                'Gulshan' => ['Gulshan 1 Circle' => [23.7806, 90.4167], 'Gulshan 2 Circle' => [23.7947, 90.4144]],
                'Banani' => ['Banani Road 11' => [23.7937, 90.4066]],
                'Mohammadpur' => ['Mohammadpur Bus Stand' => [23.7577, 90.3618]],
                'Tejgaon' => ['Tejgaon Satrasta' => [23.7590, 90.3980]],
                'Mirpur' => ['Mirpur 10 Circle' => [23.8069, 90.3687]],
                'Sayedabad' => ['Sayedabad Bus Terminal' => [23.7104, 90.4279]],
            ],
            'Chattogram' => [
                'GEC' => ['GEC Circle' => [22.3590, 91.8210]],
                'Agrabad' => ['Agrabad Badamtali' => [22.3236, 91.8123]],
            ],
            'Cumilla' => [
                'Kandirpar' => ['Kandirpar Circle' => [23.4607, 91.1809]],
            ],
        ];

        foreach ($places as $cityName => $areas) {
            $city = City::firstOrCreate(['name' => $cityName]);
            foreach ($areas as $areaName => $points) {
                $area = Area::firstOrCreate(['city_id' => $city->id, 'name' => $areaName]);
                foreach ($points as $pointName => [$lat, $lng]) {
                    PickupPoint::firstOrCreate(['area_id' => $area->id, 'name' => $pointName], ['lat' => $lat, 'lng' => $lng]);
                }
            }
        }
    }
}
