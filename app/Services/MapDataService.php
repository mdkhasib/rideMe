<?php

namespace App\Services;

use App\Models\CommuteRequest;
use App\Models\DriverPresence;
use App\Models\PickupPoint;
use App\Models\RideRequest;
use App\Models\RoutePlan;

/**
 * Everything the maps draw: posted driver routes, passenger demand, and drivers who are online.
 * One shape for the website, the admin panel and the mobile app. Passenger identities never appear;
 * demand is grouped into clusters, and only staff see request ids so they can act on them.
 */
class MapDataService
{
    /**
     * @return array{routes: list<array<string, mixed>>, demand: list<array<string, mixed>>, drivers: list<array<string, mixed>>}
     */
    public function publicData(): array
    {
        return ['routes' => $this->routes(), 'demand' => $this->demand(false), 'drivers' => $this->drivers(false)];
    }

    /**
     * @return array{routes: list<array<string, mixed>>, demand: list<array<string, mixed>>, drivers: list<array<string, mixed>>, rides: list<array<string, mixed>>}
     */
    public function adminData(): array
    {
        return [
            'routes' => $this->routes(), 'demand' => $this->demand(true), 'drivers' => $this->drivers(true),
            'rides' => RideRequest::with('passenger:id,name', 'driver:id,name', 'category:id,slug')
                ->whereIn('status', ['searching', ...RideRequest::ACTIVE_STATUSES])->latest('id')->limit(100)->get()
                ->map(fn (RideRequest $ride) => [
                    'id' => $ride->id, 'status' => $ride->status, 'category' => $ride->category->slug,
                    'passenger' => $ride->passenger->name, 'driver' => $ride->driver?->name,
                    'pickup' => ['lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng, 'label' => $ride->pickup_label],
                    'dropoff' => ['lat' => $ride->dropoff_lat, 'lng' => $ride->dropoff_lng, 'label' => $ride->dropoff_label],
                    'fare' => $ride->fare_estimate,
                ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function routes(): array
    {
        return RoutePlan::with('stops.pickupPoint', 'driver:id,name', 'vehicle.category:id,slug')
            ->where('status', 'active')->latest('id')->limit(200)->get()
            ->map(fn (RoutePlan $plan) => [
                'id' => $plan->id, 'title' => $plan->title, 'service_type' => $plan->service_type,
                'category' => $plan->vehicle->category->slug,
                'time' => substr($plan->departure_time, 0, 5), 'days' => $plan->days_of_week,
                'fare' => $plan->fare_per_seat, 'seats' => $plan->seats_offered,
                'driver' => strtok($plan->driver->name, ' '),
                'stops' => $plan->stops->map(fn ($stop) => [
                    'name' => $stop->pickupPoint->name, 'lat' => $stop->pickupPoint->lat, 'lng' => $stop->pickupPoint->lng,
                ])->all(),
            ])->all();
    }

    /**
     * Open route requests, grouped by where they start and end (to about 100 metres), purpose and arrival time.
     *
     * @return list<array<string, mixed>>
     */
    public function demand(bool $withIds): array
    {
        $centres = PickupPoint::query()->get()->groupBy('area_id')
            ->map(fn ($points) => [$points->avg('lat'), $points->avg('lng')]);

        return CommuteRequest::with('originArea:id,name', 'destinationArea:id,name')->where('status', 'open')->limit(2000)->get()
            ->map(function (CommuteRequest $request) use ($centres) {
                [$oLat, $oLng] = $request->origin_lat !== null ? [$request->origin_lat, $request->origin_lng] : ($centres[$request->origin_area_id] ?? [null, null]);
                [$dLat, $dLng] = $request->destination_lat !== null ? [$request->destination_lat, $request->destination_lng] : ($centres[$request->destination_area_id] ?? [null, null]);

                return $oLat === null || $dLat === null ? null : [
                    'id' => $request->id, 'purpose' => $request->purpose, 'arrive_by' => substr($request->arrive_by, 0, 5),
                    'days' => $request->days_of_week, 'max_fare' => $request->max_fare,
                    'origin' => ['lat' => round($oLat, 3), 'lng' => round($oLng, 3), 'name' => $request->origin_label ?: $request->originArea->name],
                    'destination' => ['lat' => round($dLat, 3), 'lng' => round($dLng, 3), 'name' => $request->destination_label ?: $request->destinationArea->name],
                ];
            })->filter()
            ->groupBy(fn (array $row) => implode('|', [$row['purpose'], $row['arrive_by'], $row['origin']['lat'], $row['origin']['lng'], $row['destination']['lat'], $row['destination']['lng']]))
            ->map(function ($group) use ($withIds) {
                $first = $group->first();

                return [
                    'people' => $group->count(), 'purpose' => $first['purpose'], 'arrive_by' => $first['arrive_by'],
                    'days' => collect($group)->flatMap(fn ($row) => $row['days'])->unique()->sort()->values()->all(),
                    'average_max_fare' => ($avg = $group->whereNotNull('max_fare')->avg('max_fare')) ? (int) round($avg) : null,
                    'origin' => $first['origin'], 'destination' => $first['destination'],
                ] + ($withIds ? ['request_ids' => $group->pluck('id')->all()] : []);
            })->sortByDesc('people')->values()->all();
    }

    /**
     * Drivers who are online now. Without staff access the positions are rounded and nobody is named.
     *
     * @return list<array<string, mixed>>
     */
    public function drivers(bool $detailed): array
    {
        $busy = RideRequest::whereIn('status', RideRequest::ACTIVE_STATUSES)->pluck('driver_id')->all();

        return DriverPresence::available()->with('user:id,name', 'vehicle.category:id,slug')->limit(300)->get()
            ->map(fn (DriverPresence $presence) => [
                'category' => $presence->vehicle?->category->slug,
                'busy' => in_array($presence->user_id, $busy, true),
                'lat' => $detailed ? $presence->lat : round($presence->lat, 3),
                'lng' => $detailed ? $presence->lng : round($presence->lng, 3),
            ] + ($detailed ? ['id' => $presence->user_id, 'name' => $presence->user->name, 'vehicle' => $presence->vehicle?->model, 'plate' => $presence->vehicle?->plate] : []))
            ->all();
    }
}
