<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DemandAssignment;
use App\Services\MapDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The map of posted driver routes and passenger demand, for everyone. */
class MapController extends Controller
{
    public function index(Request $request, MapDataService $map): View
    {
        $user = $request->user();
        $canPostRoutes = $user->hasAnyRole(['driver', 'fleet_owner']);

        return view('app.map', [
            'data' => $map->publicData(),
            'canPostRoutes' => $canPostRoutes,
            'assignments' => $canPostRoutes
                ? DemandAssignment::with('commuteRequest.originArea', 'commuteRequest.destinationArea')->where('driver_user_id', $user->id)->where('status', 'offered')->latest('id')->get()
                : collect(),
        ]);
    }
}
