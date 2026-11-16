<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        return view('app.bookings.index', [
            'bookings' => Booking::with('trip.routePlan:id,title,service_type', 'fromStop.pickupPoint:id,name', 'toStop.pickupPoint:id,name')
                ->where('user_id', $request->user()->id)->latest()->paginate(15),
        ]);
    }

    public function show(Request $request, Booking $booking): View
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $booking->load('trip.routePlan.stops.pickupPoint', 'trip.driver', 'trip.vehicle.category', 'fromStop.pickupPoint', 'toStop.pickupPoint', 'seatsTaken');

        return view('app.bookings.show', [
            'booking' => $booking,
            'live' => in_array($booking->status, ['confirmed', 'boarded'], true),
            'lastLocation' => $booking->trip->locations()->latest('recorded_at')->first(),
            'rated' => $booking->ratings()->where('from_user_id', $request->user()->id)->exists(),
        ]);
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $booking = $bookings->cancelByPassenger($booking);

        return back()->with('success', $booking->refunded_amount
            ? __('Booking cancelled. The refund is in your wallet.')
            : __('Booking cancelled. It was too close to departure for a refund.'));
    }

    public function share(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        if (! $booking->share_token) {
            $booking->update(['share_token' => Str::random(40)]);
        }

        return back()->with('share_url', route('shared-trip', $booking->share_token));
    }

    public function rate(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        $driverId = $booking->trip->driver_user_id;
        abort_unless(in_array($user->id, [$booking->user_id, $driverId], true), 403);

        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        if ($booking->status !== 'completed' || $booking->ratings()->where('from_user_id', $user->id)->exists()) {
            return back()->withErrors(['stars' => __('This ride cannot be rated now.')]);
        }

        $toUserId = $user->id === $booking->user_id ? $driverId : $booking->user_id;
        $booking->ratings()->create($data + ['from_user_id' => $user->id, 'to_user_id' => $toUserId]);

        $rated = User::find($toUserId);
        $rated->rating_avg = round(Rating::where('to_user_id', $toUserId)->avg('stars'), 2);
        $rated->rating_count = Rating::where('to_user_id', $toUserId)->count();
        $rated->save();

        return back()->with('success', __('Thanks for the rating.'));
    }
}
