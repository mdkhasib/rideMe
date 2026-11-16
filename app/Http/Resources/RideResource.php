<?php

namespace App\Http\Resources;

use App\Models\RideRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An on-demand ride as the passenger or the driver sees it. Same shape for the website and the mobile app.
 * The start code is shown only to the passenger, and phone numbers only while the ride is live.
 *
 * @mixin RideRequest
 */
class RideResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ride = $this->resource->loadMissing('driver.driverPresence', 'vehicle', 'category', 'passenger');
        $viewerId = $request->user()?->id;
        $isPassenger = $viewerId === $ride->passenger_id;
        $live = $ride->isActive();
        $presence = $ride->driver?->driverPresence;

        return [
            'id' => $ride->id,
            'status' => $ride->status,
            'category' => $ride->category->slug,
            'pickup' => ['lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng, 'label' => $ride->pickup_label],
            'dropoff' => ['lat' => $ride->dropoff_lat, 'lng' => $ride->dropoff_lng, 'label' => $ride->dropoff_label],
            'distance_km' => $ride->distance_km,
            'fare' => ['estimate' => $ride->fare_estimate, 'final' => $ride->fare_final, 'surge' => $ride->surge_multiplier, 'commission' => $ride->commission],
            'payment' => ['method' => $ride->payment_method, 'status' => $ride->payment_status, 'refunded' => $ride->refunded_amount],
            'cancellation' => $ride->status === 'cancelled' ? ['by' => $ride->cancelled_by, 'reason' => $ride->cancel_reason, 'fee' => $ride->cancellation_fee] : null,
            'start_code' => $isPassenger && in_array($ride->status, ['accepted', 'arrived'], true) ? $ride->start_code : null,
            'driver' => $ride->driver ? [
                'id' => $ride->driver->id,
                'name' => $ride->driver->name,
                'rating' => (float) $ride->driver->rating_avg,
                'phone' => $live ? $ride->driver->phone : null,
                'vehicle' => $ride->vehicle?->only('model', 'plate', 'colour'),
                'location' => $live && $presence?->lat ? ['lat' => $presence->lat, 'lng' => $presence->lng, 'updated_at' => $presence->last_seen_at] : null,
            ] : null,
            'passenger' => ! $isPassenger ? [
                'name' => $ride->passenger->name,
                'rating' => (float) $ride->passenger->rating_avg,
                'phone' => $live ? $ride->passenger->phone : null,
            ] : null,
            'search_expires_at' => $ride->status === 'searching' ? $ride->search_expires_at : null,
            'requested_at' => $ride->created_at,
            'accepted_at' => $ride->accepted_at,
            'arrived_at' => $ride->arrived_at,
            'started_at' => $ride->started_at,
            'completed_at' => $ride->completed_at,
        ];
    }
}
