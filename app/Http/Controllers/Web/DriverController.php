<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RouteStop;
use App\Models\Trip;
use App\Services\TripService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What a driver does on the road. A hired driver sees only the trips assigned to them. */
class DriverController extends Controller
{
    public function trips(Request $request): View
    {
        $date = $request->date('date') ?? today();

        return view('app.driver.trips', [
            'date' => $date,
            'trips' => Trip::with('routePlan:id,title,service_type', 'vehicle:id,plate,model')
                ->where('driver_user_id', $request->user()->id)->whereDate('date', $date)->orderBy('departure_at')->get(),
            'upcoming' => Trip::with('routePlan:id,title')->where('driver_user_id', $request->user()->id)
                ->whereIn('status', ['scheduled', 'confirmed'])->where('seats_booked', '>', 0)->where('departure_at', '>', now())
                ->orderBy('departure_at')->limit(8)->get(),
        ]);
    }

    public function trip(Request $request, Trip $trip): View
    {
        $this->authorizeDriver($request, $trip);
        $trip->load('routePlan.stops.pickupPoint', 'vehicle');

        return view('app.driver.trip', [
            'trip' => $trip,
            'bookings' => $trip->bookings()->whereIn('status', ['confirmed', 'boarded', 'no_show', 'completed'])->with('user', 'seatsTaken')->get(),
            'arrivals' => $trip->arrivals()->pluck('arrived_at', 'route_stop_id'),
        ]);
    }

    public function act(Request $request, Trip $trip, string $action, TripService $trips): RedirectResponse
    {
        $this->authorizeDriver($request, $trip);

        $message = match ($action) {
            'start' => [$trips->start($trip), __('Trip started. Passengers have been told you are on the way.')][1],
            'complete' => [$trips->complete($trip), __('Trip completed and earnings settled.')][1],
            'cancel' => [$trips->cancel($trip, 'driver', $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']), __('Trip cancelled. Passengers were refunded.')][1],
            'location' => $this->location($request, $trip),
            default => abort(404),
        };

        return back()->with('success', $message);
    }

    public function arrive(Request $request, Trip $trip, RouteStop $stop, TripService $trips): RedirectResponse
    {
        $this->authorizeDriver($request, $trip);
        $trips->arriveAtStop($trip, $stop);

        return back()->with('success', __('Arrival recorded.'));
    }

    public function board(Request $request, Trip $trip, Booking $booking, TripService $trips): RedirectResponse
    {
        $this->authorizeDriver($request, $trip);
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $trips->board($trip, $booking, trim($data['code']));

        return back()->with('success', __('Passenger boarded.'));
    }

    public function noShow(Request $request, Trip $trip, Booking $booking, TripService $trips): RedirectResponse
    {
        $this->authorizeDriver($request, $trip);
        $trips->markNoShow($trip, $booking);

        return back()->with('success', __('Marked as no-show.'));
    }

    private function location(Request $request, Trip $trip): string
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        abort_unless($trip->status === 'in_progress', 422);
        $trip->locations()->create($data + ['recorded_at' => now()]);

        return __('Location shared with passengers.');
    }

    private function authorizeDriver(Request $request, Trip $trip): void
    {
        abort_unless($trip->driver_user_id === $request->user()->id, 403);
    }
}
