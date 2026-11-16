<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Trip;
use Illuminate\Http\Request;

class TripController extends Controller
{
    /** Trip details for a passenger, including the seat map where seats can be chosen. */
    public function show(Trip $trip)
    {
        $trip->load('routePlan.stops.pickupPoint:id,name,lat,lng', 'vehicle.category:id,slug,name,seat_selection', 'driver:id,name,rating_avg,rating_count');
        $taken = $trip->bookingSeats()->pluck('seat_label');

        return ['data' => [
            'id' => $trip->id,
            'title' => $trip->routePlan->title,
            'service_type' => $trip->routePlan->service_type,
            'date' => $trip->date->toDateString(),
            'departure_at' => $trip->departure_at,
            'status' => $trip->status,
            'fare_per_seat' => $trip->routePlan->fare_per_seat,
            'women_only' => $trip->routePlan->women_only,
            'luggage_kg_included' => $trip->routePlan->luggage_kg_included,
            'extra_luggage_fee_per_kg' => $trip->routePlan->extra_luggage_fee_per_kg,
            'seats_total' => $trip->seats_total,
            'seats_left' => $trip->seatsLeft(),
            'driver' => $trip->driver,
            'vehicle' => $trip->vehicle->only('id', 'model', 'colour') + ['category' => $trip->vehicle->category->slug],
            'stops' => $trip->routePlan->stops->map(fn ($s) => [
                'id' => $s->id, 'sequence' => $s->sequence, 'name' => $s->pickupPoint->name,
                'lat' => $s->pickupPoint->lat, 'lng' => $s->pickupPoint->lng,
                'time' => $trip->departure_at->copy()->addMinutes($s->offset_minutes),
            ]),
            'seat_map' => $trip->vehicle->category->seat_selection
                ? collect($trip->vehicle->seat_labels)->map(fn ($label) => ['label' => $label, 'taken' => $taken->contains($label)])
                : null,
        ]];
    }

    /** Live position, for people on the trip and whoever runs it. */
    public function track(Request $request, Trip $trip)
    {
        $user = $request->user();
        $allowed = $trip->driver_user_id === $user->id
            || $trip->routePlan->owner_user_id === $user->id
            || Booking::where('trip_id', $trip->id)->where('user_id', $user->id)->whereIn('status', ['confirmed', 'boarded'])->exists();
        abort_unless($allowed, 403);

        return ['data' => [
            'status' => $trip->status,
            'location' => $trip->locations()->latest('recorded_at')->first(['lat', 'lng', 'recorded_at']),
            'stops_reached' => $trip->arrivals()->pluck('arrived_at', 'route_stop_id'),
        ]];
    }
}
