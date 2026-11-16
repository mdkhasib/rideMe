<?php

namespace App\Services;

use App\Models\CommuteRequest;
use App\Models\RoutePlan;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SearchService
{
    public function __construct(private FareService $fares) {}

    /**
     * Trips on a date that pass a pickup place and then a drop place.
     * $filters: date, from_area_id|from_city_id, to_area_id|to_city_id, service_type, arrive_by (H:i), max_fare
     */
    public function trips(User $user, array $filters): Collection
    {
        $trips = Trip::query()
            ->with('routePlan.stops.pickupPoint.area', 'routePlan.vehicle.category', 'routePlan.driver.driverProfile')
            ->whereDate('date', $filters['date'])
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->where('departure_at', '>', now())
            ->whereColumn('seats_booked', '<', 'seats_total')
            ->whereHas('routePlan', function ($q) use ($filters, $user) {
                $q->where('status', 'active')
                    ->when($filters['service_type'] ?? null, fn ($q, $s) => $q->where('service_type', $s))
                    ->when($user->gender !== 'female', fn ($q) => $q->where('women_only', false));
            })
            ->get();

        return $trips->map(function (Trip $trip) use ($filters) {
            $plan = $trip->routePlan;
            [$from, $to] = $this->matchStops($plan, $filters);
            if (! $from) {
                return null;
            }

            $fare = $this->fares->segmentFare($plan, $from, $to);
            $arrival = $trip->departure_at->copy()->addMinutes($to->offset_minutes);

            if (! empty($filters['max_fare']) && $fare > $filters['max_fare']) {
                return null;
            }
            if (! empty($filters['arrive_by'])) {
                $limit = Carbon::parse($trip->date->toDateString().' '.$filters['arrive_by'])->addMinutes($plan->arrival_window_minutes);
                if ($arrival->gt($limit)) {
                    return null;
                }
            }

            return [
                'trip_id' => $trip->id,
                'route_plan_id' => $plan->id,
                'title' => $plan->title,
                'service_type' => $plan->service_type,
                'vehicle' => ['category' => $plan->vehicle->category->slug, 'model' => $plan->vehicle->model, 'seat_selection' => $plan->vehicle->category->seat_selection],
                'driver' => ['name' => $plan->driver->name, 'rating' => (float) $plan->driver->rating_avg, 'punctuality' => $plan->driver->driverProfile?->punctuality_score],
                'from_stop' => ['id' => $from->id, 'name' => $from->pickupPoint->name, 'time' => $trip->departure_at->copy()->addMinutes($from->offset_minutes)->toIso8601String()],
                'to_stop' => ['id' => $to->id, 'name' => $to->pickupPoint->name, 'time' => $arrival->toIso8601String()],
                'fare' => $fare,
                'seats_left' => $trip->seatsLeft(),
                'women_only' => $plan->women_only,
                'status' => $trip->status,
                'plans' => array_filter(['weekly' => $plan->weekly_price, 'monthly' => $plan->monthly_price, 'yearly' => $plan->yearly_price]),
            ];
        })->filter()->sortBy([['driver.punctuality', 'desc'], ['fare', 'asc']])->values();
    }

    /** Route plans that suit a saved commute request. */
    public function plansFor(CommuteRequest $request): Collection
    {
        $filters = ['from_area_id' => $request->origin_area_id, 'to_area_id' => $request->destination_area_id];

        return RoutePlan::with('stops.pickupPoint.area', 'driver.driverProfile')
            ->where('status', 'active')
            ->when(! $request->women_only, fn ($q) => $q->where('women_only', false), fn ($q) => $q->where('women_only', true))
            ->get()
            ->map(function (RoutePlan $plan) use ($request, $filters) {
                [$from, $to] = $this->matchStops($plan, $filters);
                if (! $from || ! array_intersect(array_map('intval', $plan->days_of_week), array_map('intval', $request->days_of_week))) {
                    return null;
                }

                $fare = $this->fares->segmentFare($plan, $from, $to);
                $arrival = Carbon::parse($plan->departure_time)->addMinutes($to->offset_minutes);
                $wanted = Carbon::parse($request->arrive_by);

                if (($request->max_fare && $fare > $request->max_fare) || $arrival->gt($wanted->copy()->addMinutes($plan->arrival_window_minutes)) || $arrival->lt($wanted->copy()->subMinutes(60))) {
                    return null;
                }

                return [
                    'route_plan_id' => $plan->id, 'title' => $plan->title, 'fare' => $fare,
                    'from_stop_id' => $from->id, 'to_stop_id' => $to->id,
                    'arrives_at' => $arrival->format('H:i'), 'days_of_week' => $plan->days_of_week,
                    'punctuality' => $plan->driver->driverProfile?->punctuality_score,
                    'plans' => array_filter(['weekly' => $plan->weekly_price, 'monthly' => $plan->monthly_price, 'yearly' => $plan->yearly_price]),
                ];
            })->filter()->sortBy([['punctuality', 'desc'], ['fare', 'asc']])->values();
    }

    /** First stop in the pickup place and the last later stop in the drop place, or [null, null]. */
    private function matchStops(RoutePlan $plan, array $filters): array
    {
        $in = fn ($stop, string $side) => isset($filters["{$side}_area_id"])
            ? $stop->pickupPoint->area_id === (int) $filters["{$side}_area_id"]
            : (isset($filters["{$side}_city_id"]) && $stop->pickupPoint->area->city_id === (int) $filters["{$side}_city_id"]);

        $from = $plan->stops->first(fn ($s) => $in($s, 'from'));
        $to = $from ? $plan->stops->last(fn ($s) => $s->sequence > $from->sequence && $in($s, 'to')) : null;

        return $to ? [$from, $to] : [null, null];
    }
}
