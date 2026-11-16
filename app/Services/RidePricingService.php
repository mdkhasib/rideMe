<?php

namespace App\Services;

use App\Contracts\MapsProvider;
use App\Models\RidePricing;
use App\Support\Geo;

class RidePricingService
{
    public function __construct(private MapsProvider $maps) {}

    public function pricingFor(int $categoryId): RidePricing
    {
        $pricing = RidePricing::with('category')->where('vehicle_category_id', $categoryId)->where('is_active', true)->first();
        Fail::unless((bool) $pricing, 'vehicle_category_id', 'On-demand rides are not available for this vehicle type.');

        return $pricing;
    }

    /**
     * The upfront fare for one vehicle type: base + distance, times the surge set by the admin, never below the minimum.
     *
     * @return array{pricing: RidePricing, distance_km: float, surge_multiplier: float, fare: int}
     */
    public function quote(int $categoryId, float $pickupLat, float $pickupLng, float $dropoffLat, float $dropoffLng): array
    {
        $pricing = $this->pricingFor($categoryId);

        $straight = Geo::distanceKm($pickupLat, $pickupLng, $dropoffLat, $dropoffLng);
        Fail::unless($straight >= config('rideme.ride.min_distance_km'), 'dropoff', 'The drop-off is too close to the pickup.');
        Fail::unless($straight <= config('rideme.ride.max_distance_km'), 'dropoff', 'This is too far for a ride now. Use an intercity trip instead.');

        $km = round($this->maps->distanceKm($pickupLat, $pickupLng, $dropoffLat, $dropoffLng), 2);
        $raw = ($pricing->base_fare + $pricing->per_km * $km) * $pricing->surge_multiplier;
        $fare = max($pricing->minimum_fare, (int) (round($raw / 100) * 100));

        return ['pricing' => $pricing, 'distance_km' => $km, 'surge_multiplier' => $pricing->surge_multiplier, 'fare' => $fare];
    }

    /**
     * A quote for every vehicle type that has an active price list.
     *
     * @return list<array{category: string, name: string, distance_km: float, fare: int, surge_multiplier: float}>
     */
    public function quoteAll(float $pickupLat, float $pickupLng, float $dropoffLat, float $dropoffLng): array
    {
        return RidePricing::with('category')->where('is_active', true)->get()
            ->map(function (RidePricing $pricing) use ($pickupLat, $pickupLng, $dropoffLat, $dropoffLng) {
                $quote = $this->quote($pricing->vehicle_category_id, $pickupLat, $pickupLng, $dropoffLat, $dropoffLng);

                return [
                    'vehicle_category_id' => $pricing->vehicle_category_id,
                    'category' => $pricing->category->slug,
                    'name' => $pricing->category->name,
                    'distance_km' => $quote['distance_km'],
                    'fare' => $quote['fare'],
                    'surge_multiplier' => $quote['surge_multiplier'],
                ];
            })->values()->all();
    }
}
