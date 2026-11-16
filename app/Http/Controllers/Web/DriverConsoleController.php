<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\DriverRideController as DriverRideApi;
use App\Http\Controllers\Controller;
use App\Models\RidePricing;
use App\Models\RideRequest;
use App\Services\RideDispatchService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The driver's on-demand screen: go online, take rides, drive them. */
class DriverConsoleController extends Controller
{
    public function index(Request $request, RideDispatchService $rides, DriverRideApi $api): View
    {
        $user = $request->user();
        $categories = RidePricing::where('is_active', true)->pluck('vehicle_category_id');
        $today = RideRequest::where('driver_id', $user->id)->where('status', 'completed')->whereDate('completed_at', today());

        return view('app.driver.console', [
            'state' => $api->state($request, $rides)['data'],
            'vehicles' => $user->vehicles()->where('status', 'approved')->whereIn('vehicle_category_id', $categories)->with('category:id,name')->get(['id', 'model', 'plate', 'vehicle_category_id']),
            'approved' => (bool) ($user->driverProfile?->isApproved() && $user->driverProfile->driver_type !== 'hired'),
            'todayRides' => (clone $today)->count(),
            'todayEarnings' => (int) (clone $today)->sum('fare_final') - (int) (clone $today)->sum('commission'),
            'recent' => RideRequest::with('category:id,name')->where('driver_id', $user->id)->latest('id')->limit(8)->get(),
        ]);
    }
}
