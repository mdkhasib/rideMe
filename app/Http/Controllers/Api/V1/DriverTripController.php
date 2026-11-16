<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RouteStop;
use App\Models\Trip;
use App\Services\TripService;
use Illuminate\Http\Request;

/** What a driver needs on the road. A hired driver sees only trips assigned to them. */
class DriverTripController extends Controller
{
    public function index(Request $request)
    {
        $date = $request->date('date') ?? today();

        return ['data' => Trip::with('routePlan:id,title,service_type', 'vehicle:id,plate,model')
            ->where('driver_user_id', $request->user()->id)->whereDate('date', $date)->orderBy('departure_at')->get()];
    }

    /** The manifest: stops in order with who gets on where. No fares or earnings. */
    public function show(Request $request, Trip $trip)
    {
        $this->authorizeDriver($request, $trip);
        $trip->load('routePlan.stops.pickupPoint:id,name,lat,lng', 'vehicle:id,plate,model');
        $bookings = $trip->bookings()->whereIn('status', ['confirmed', 'boarded', 'no_show', 'completed'])->with('user:id,name,phone,gender,rating_avg', 'seatsTaken')->get();
        $arrivals = $trip->arrivals()->pluck('arrived_at', 'route_stop_id');

        return ['data' => [
            'id' => $trip->id,
            'title' => $trip->routePlan->title,
            'status' => $trip->status,
            'departure_at' => $trip->departure_at,
            'vehicle' => $trip->vehicle,
            'seats_booked' => $trip->seats_booked,
            'stops' => $trip->routePlan->stops->map(fn (RouteStop $stop) => [
                'id' => $stop->id, 'sequence' => $stop->sequence, 'name' => $stop->pickupPoint->name,
                'lat' => $stop->pickupPoint->lat, 'lng' => $stop->pickupPoint->lng,
                'time' => $trip->departure_at->copy()->addMinutes($stop->offset_minutes),
                'arrived_at' => $arrivals[$stop->id] ?? null,
                'pickups' => $bookings->where('from_stop_id', $stop->id)->values()->map(fn (Booking $b) => [
                    'booking_id' => $b->id, 'status' => $b->status, 'seats' => $b->seats,
                    'seat_labels' => $b->seatsTaken->pluck('seat_label'),
                    'passenger' => $b->user->only('name', 'phone', 'gender', 'rating_avg'),
                    'pay_cash' => $b->payment_method === 'cash' ? $b->fare_total : 0,
                ]),
                'drops' => $bookings->where('to_stop_id', $stop->id)->pluck('id'),
            ]),
        ]];
    }

    public function start(Request $request, Trip $trip, TripService $service)
    {
        $this->authorizeDriver($request, $trip);

        return ['data' => $service->start($trip)];
    }

    public function arrive(Request $request, Trip $trip, RouteStop $stop, TripService $service)
    {
        $this->authorizeDriver($request, $trip);

        return ['data' => $service->arriveAtStop($trip, $stop)];
    }

    public function board(Request $request, Trip $trip, Booking $booking, TripService $service)
    {
        $this->authorizeDriver($request, $trip);
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);

        return ['data' => $service->board($trip, $booking, $data['code'])->only('id', 'status', 'boarded_at')];
    }

    public function noShow(Request $request, Trip $trip, Booking $booking, TripService $service)
    {
        $this->authorizeDriver($request, $trip);

        return ['data' => $service->markNoShow($trip, $booking)->only('id', 'status')];
    }

    public function location(Request $request, Trip $trip)
    {
        $this->authorizeDriver($request, $trip);
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        abort_unless($trip->status === 'in_progress', 422, __('Start the trip first.'));

        $trip->locations()->create($data + ['recorded_at' => now()]);

        return response()->noContent();
    }

    public function complete(Request $request, Trip $trip, TripService $service)
    {
        $this->authorizeDriver($request, $trip);

        return ['data' => $service->complete($trip)];
    }

    public function cancel(Request $request, Trip $trip, TripService $service)
    {
        $this->authorizeDriver($request, $trip);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return ['data' => $service->cancel($trip, 'driver', $data['reason'])];
    }

    private function authorizeDriver(Request $request, Trip $trip): void
    {
        abort_unless($trip->driver_user_id === $request->user()->id, 403);
    }
}
