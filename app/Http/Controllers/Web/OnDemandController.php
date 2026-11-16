<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\RideController as RideApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\RideResource;
use App\Models\PickupPoint;
use App\Models\RidePricing;
use App\Models\RideRequest;
use App\Services\RideDispatchService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Book a bike or car now, follow the ride, see past rides. */
class OnDemandController extends Controller
{
    public function index(Request $request, RideDispatchService $rides, WalletService $wallets): View|RedirectResponse
    {
        if ($current = $rides->currentRideOfPassenger($request->user())) {
            return redirect()->route('app.ride.show', $current);
        }

        return view('app.ride.index', [
            'points' => PickupPoint::where('is_active', true)->orderBy('name')->get(['id', 'name', 'lat', 'lng']),
            'categories' => RidePricing::with('category')->where('is_active', true)->get(),
            'balance' => $wallets->balance($request->user()),
            'cashAllowed' => (bool) config('rideme.booking.cash_allowed'),
        ]);
    }

    public function store(Request $request, RideDispatchService $rides): RedirectResponse
    {
        $data = $request->validate(RideApi::placeRules() + [
            'vehicle_category_id' => ['required', 'exists:vehicle_categories,id'],
            'pickup_label' => ['nullable', 'string', 'max:150'],
            'dropoff_label' => ['nullable', 'string', 'max:150'],
            'payment_method' => ['required', 'in:wallet,cash'],
        ]);

        $ride = $rides->request($request->user(), $data);

        return redirect()->route('app.ride.show', $ride)->with('success', __('Looking for a driver near you.'));
    }

    public function show(Request $request, RideRequest $ride): View
    {
        abort_unless($ride->passenger_id === $request->user()->id, 403);

        return view('app.ride.show', ['ride' => (new RideResource($ride))->resolve($request)]);
    }

    public function history(Request $request): View
    {
        return view('app.ride.history', [
            'rides' => RideRequest::with('category:id,name', 'driver:id,name')->where('passenger_id', $request->user()->id)->latest('id')->paginate(15),
        ]);
    }
}
