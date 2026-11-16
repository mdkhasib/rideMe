<?php

namespace App\Services;

use App\Contracts\MapsProvider;
use App\Models\PickupPoint;
use App\Models\RoutePlan;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

class RoutePlanService
{
    public function __construct(private FareService $fares, private TripGenerator $generator, private MapsProvider $maps) {}

    /** Create a route plan for an independent driver or a fleet owner, enforcing every posting rule. */
    public function create(User $user, array $data): RoutePlan
    {
        $vehicle = Vehicle::with('category')->find($data['vehicle_id']);
        $fleet = $user->fleet;
        $viaFleet = $vehicle && $fleet && $vehicle->fleet_id === $fleet->id && $user->hasRole('fleet_owner');

        Fail::unless($vehicle && ($viaFleet || ($vehicle->isOwnedBy($user) && ! $vehicle->fleet_id)), 'vehicle_id', 'This is not your vehicle.');
        Fail::unless($vehicle->isApproved(), 'vehicle_id', 'This vehicle is not verified yet.');
        Fail::unless($vehicle->category->carries_passengers, 'vehicle_id', 'This vehicle type cannot carry passengers.');

        if ($viaFleet) {
            $driverId = (int) ($data['driver_user_id'] ?? 0);
            Fail::unless($fleet->hasActiveDriver($driverId), 'driver_user_id', 'Choose a driver from your fleet.');
            $driverType = 'professional';
        } else {
            Fail::unless($user->hasRole('driver') && $user->driverProfile?->isApproved(), 'vehicle_id', 'Only verified drivers can post routes.');
            $driverId = $user->id;
            $driverType = $user->driverProfile->driver_type;
        }

        $service = $data['service_type'];
        if ($service === 'bus') {
            Fail::unless($vehicle->category->seat_selection, 'service_type', 'Bus routes need a bus or microbus.');
        }

        // Seat and plan limits by driver type.
        $rules = config("rideme.driver_rules.$driverType", []);
        $maxSeats = min($vehicle->seats, $rules['max_seats'] ?? $vehicle->seats);
        Fail::unless($data['seats_offered'] <= $maxSeats, 'seats_offered', "You can offer at most {$maxSeats} seats.");
        if (isset($rules['max_active_plans'])) {
            $active = RoutePlan::where('owner_user_id', $user->id)->where('status', 'active')->count();
            Fail::unless($active < $rules['max_active_plans'], 'service_type', "You can run at most {$rules['max_active_plans']} routes.");
        }

        // Stops, distance and scope.
        $points = PickupPoint::with('area')->whereIn('id', collect($data['stops'])->pluck('pickup_point_id'))->get()->keyBy('id');
        $stops = [];
        $km = 0.0;
        $previous = null;
        $previousOffset = -1;
        foreach (array_values($data['stops']) as $i => $stop) {
            $point = $points->get($stop['pickup_point_id']);
            Fail::unless($point && $point->is_active, 'stops', 'One of the pickup points is not available.');
            $offset = $i === 0 ? 0 : (int) $stop['offset_minutes'];
            Fail::unless($offset > $previousOffset, 'stops', 'Stop times must be in increasing order.');
            if ($previous) {
                $km += $this->maps->distanceKm($previous->lat, $previous->lng, $point->lat, $point->lng);
            }
            $stops[] = ['pickup_point_id' => $point->id, 'sequence' => $i + 1, 'offset_minutes' => $offset, 'distance_from_start_km' => round($km, 2)];
            $previous = $point;
            $previousOffset = $offset;
        }
        $km = round($km, 2);
        Fail::unless($km > 0, 'stops', 'The stops must be different places.');

        $first = $points->get($stops[0]['pickup_point_id']);
        $last = $points->get($stops[count($stops) - 1]['pickup_point_id']);
        $sameCity = $first->area->city_id === $last->area->city_id;
        Fail::unless($service !== 'intercity' || ! $sameCity, 'service_type', 'An intercity route must end in another city.');
        Fail::unless($service === 'intercity' || $sameCity, 'service_type', 'Routes between cities must use the intercity service.');

        // Fares.
        $this->fares->assertSeatFare($vehicle, $service, $driverType, (int) $data['fare_per_seat'], $km);
        foreach (['weekly', 'monthly', 'yearly'] as $period) {
            if (! empty($data["{$period}_price"])) {
                $this->fares->assertPlanPrice($period, (int) $data["{$period}_price"], (int) $data['fare_per_seat'], count($data['days_of_week']));
            }
        }

        if (! empty($data['women_only'])) {
            Fail::unless(User::find($driverId)?->gender === 'female', 'women_only', 'Women-only routes need a female driver.');
        }

        $plan = DB::transaction(function () use ($user, $data, $vehicle, $viaFleet, $fleet, $driverId, $driverType, $service, $stops, $km, $first, $last) {
            $plan = RoutePlan::create([
                'owner_user_id' => $user->id,
                'fleet_id' => $viaFleet ? $fleet->id : null,
                'driver_user_id' => $driverId,
                'vehicle_id' => $vehicle->id,
                'service_type' => $service,
                'driver_type' => $driverType,
                'title' => $data['title'] ?? ($first->name.' → '.$last->name),
                'days_of_week' => array_values(array_unique(array_map('intval', $data['days_of_week']))),
                'start_date' => $data['start_date'] ?? today()->toDateString(),
                'end_date' => $data['end_date'] ?? null,
                'departure_time' => $data['departure_time'],
                'arrival_window_minutes' => $data['arrival_window_minutes'] ?? 15,
                'distance_km' => $km,
                'seats_offered' => $data['seats_offered'],
                'fare_per_seat' => $data['fare_per_seat'],
                'min_seats_to_confirm' => $data['min_seats_to_confirm'] ?? 1,
                'women_only' => (bool) ($data['women_only'] ?? false),
                'weekly_price' => $data['weekly_price'] ?? null,
                'monthly_price' => $data['monthly_price'] ?? null,
                'yearly_price' => $data['yearly_price'] ?? null,
                'luggage_kg_included' => $data['luggage_kg_included'] ?? 0,
                'extra_luggage_fee_per_kg' => $data['extra_luggage_fee_per_kg'] ?? 0,
            ]);

            $plan->stops()->createMany($stops);
            $this->generator->generate($plan);

            return $plan->load('stops.pickupPoint');
        });

        $demand = app(DemandAssignmentService::class);
        if (! empty($data['demand_assignment_id'])) {
            $demand->fulfil($user, (int) $data['demand_assignment_id'], $plan);
        }
        $demand->notifyMatching($plan);

        return $plan;
    }
}
