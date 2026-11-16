<?php

namespace App\Http\Resources;

use App\Models\RideOffer;
use App\Services\FareService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ride offered to a driver: where, how far away, and what they would earn.
 *
 * @mixin RideOffer
 */
class RideOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $offer = $this->resource;
        $ride = $offer->ride->loadMissing('category');
        $fare = $ride->fare_estimate;

        return [
            'id' => $offer->id,
            'ride_id' => $ride->id,
            'category' => $ride->category->slug,
            'distance_to_pickup_km' => $offer->distance_km,
            'trip_km' => $ride->distance_km,
            'seconds_left' => max(0, (int) now()->diffInSeconds($offer->expires_at, false)),
            'expires_at' => $offer->expires_at,
            'pickup' => ['lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng, 'label' => $ride->pickup_label],
            'dropoff' => ['lat' => $ride->dropoff_lat, 'lng' => $ride->dropoff_lng, 'label' => $ride->dropoff_label],
            'fare' => $fare,
            'earnings' => $fare - app(FareService::class)->commission('ondemand', $fare),
            'payment_method' => $ride->payment_method,
        ];
    }
}
