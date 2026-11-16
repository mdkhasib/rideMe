<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RentalBooking;
use App\Models\Subscription;
use App\Models\Trip;
use App\Services\RideDispatchService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, WalletService $wallets, RideDispatchService $rides): View
    {
        $user = $request->user();

        $upcoming = Booking::with('trip.routePlan.stops.pickupPoint', 'fromStop.pickupPoint', 'toStop.pickupPoint')
            ->where('user_id', $user->id)->whereIn('status', ['confirmed', 'boarded'])
            ->whereHas('trip', fn ($q) => $q->where('departure_at', '>', now()->subHours(3)))
            ->get()->sortBy('trip.departure_at')->take(5)->values();

        $driving = $user->hasAnyRole(['driver', 'hired_driver'])
            ? Trip::with('routePlan.stops.pickupPoint')->where('driver_user_id', $user->id)
                ->whereIn('status', ['scheduled', 'confirmed', 'in_progress'])->where('departure_at', '>', now()->subHours(3))
                ->orderBy('departure_at')->limit(5)->get()
            : collect();

        return view('app.dashboard', [
            'currentRide' => $rides->currentRideOfPassenger($user),
            'driverRide' => $rides->currentRideOfDriver($user),
            'balance' => $wallets->balance($user),
            'upcoming' => $upcoming,
            'driving' => $driving,
            'plans' => Subscription::where('user_id', $user->id)->where('status', 'active')->count(),
            'rentals' => RentalBooking::where('user_id', $user->id)->whereIn('status', ['requested', 'accepted', 'active'])->count(),
            'driverProfile' => $user->driverProfile,
            'ownerProfiles' => $user->ownerProfiles,
        ]);
    }
}
