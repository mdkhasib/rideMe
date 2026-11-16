<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $bookings = Booking::with('trip.routePlan:id,title,service_type', 'fromStop.pickupPoint:id,name', 'toStop.pickupPoint:id,name')
            ->where('user_id', $request->user()->id)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->cursorPaginate(20);

        return $bookings;
    }

    public function store(Request $request, Trip $trip, BookingService $service)
    {
        $data = $request->validate([
            'from_stop_id' => ['required', 'integer'],
            'to_stop_id' => ['required', 'integer'],
            'seats' => ['nullable', 'integer', 'between:1,10'],
            'seat_labels' => ['nullable', 'array'],
            'seat_labels.*' => ['string', 'max:10'],
            'payment_method' => ['nullable', 'in:wallet,cash'],
            'luggage_kg' => ['nullable', 'integer', 'between:0,200'],
        ]);

        $booking = $service->book(
            $request->user(), $trip, $data['from_stop_id'], $data['to_stop_id'], $data['seats'] ?? 1,
            $data['seat_labels'] ?? [], $data['payment_method'] ?? 'wallet', $data['luggage_kg'] ?? 0,
        );

        return response()->json(['data' => $this->present($booking)], 201);
    }

    public function show(Request $request, Booking $booking)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        return ['data' => $this->present($booking)];
    }

    public function cancel(Request $request, Booking $booking, BookingService $service)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        return ['data' => $this->present($service->cancelByPassenger($booking))];
    }

    /** A link the passenger can send to family to follow the trip. */
    public function share(Request $request, Booking $booking)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        if (! $booking->share_token) {
            $booking->update(['share_token' => Str::random(40)]);
        }

        return ['data' => ['url' => url('/api/v1/track/'.$booking->share_token)]];
    }

    /** The passenger's own view: includes the boarding code, the QR ticket code and the driver's contact. */
    private function present(Booking $booking): array
    {
        $booking->load('trip.routePlan:id,title,service_type', 'trip.driver:id,name,phone,rating_avg', 'trip.vehicle:id,plate,model,colour', 'fromStop.pickupPoint:id,name', 'toStop.pickupPoint:id,name', 'seatsTaken');
        $active = in_array($booking->status, ['confirmed', 'boarded'], true);

        return [
            'id' => $booking->id,
            'status' => $booking->status,
            'cancelled_by' => $booking->cancelled_by,
            'trip_id' => $booking->trip_id,
            'trip_status' => $booking->trip->status,
            'title' => $booking->trip->routePlan->title,
            'service_type' => $booking->trip->routePlan->service_type,
            'departure_at' => $booking->trip->departure_at,
            'from_stop' => $booking->fromStop->pickupPoint->name,
            'to_stop' => $booking->toStop->pickupPoint->name,
            'seats' => $booking->seats,
            'seat_labels' => $booking->seatsTaken->pluck('seat_label'),
            'luggage_kg' => $booking->luggage_kg,
            'fare_total' => $booking->fare_total,
            'payment_method' => $booking->payment_method,
            'payment_status' => $booking->payment_status,
            'refunded_amount' => $booking->refunded_amount,
            'subscription_id' => $booking->subscription_id,
            'boarding_code' => $active ? $booking->boarding_code : null,
            'ticket_code' => $active ? $booking->ticket_code : null,
            'driver' => [
                'name' => $booking->trip->driver->name,
                'rating' => (float) $booking->trip->driver->rating_avg,
                // Contact details only while the booking is live.
                'phone' => $active ? $booking->trip->driver->phone : null,
            ],
            'vehicle' => $booking->trip->vehicle->only('plate', 'model', 'colour'),
        ];
    }
}
