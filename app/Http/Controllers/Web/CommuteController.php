<?php

namespace App\Http\Controllers\Web;

use App\Actions\Commute\CreateCommuteRequest;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\CommuteRequest;
use App\Models\PickupPoint;
use App\Services\SearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "I travel here to there on these days": route requests that drivers and admin see as demand. */
class CommuteController extends Controller
{
    public function index(Request $request, SearchService $search): View
    {
        $requests = CommuteRequest::with('originArea:id,name', 'destinationArea:id,name')
            ->where('user_id', $request->user()->id)->where('status', 'open')->latest()->get();

        return view('app.commute.index', [
            'areas' => Area::with('city:id,name')->orderBy('name')->get(),
            'points' => PickupPoint::where('is_active', true)->orderBy('name')->get(['id', 'name', 'lat', 'lng']),
            'requests' => $requests,
            'matches' => $requests->mapWithKeys(fn (CommuteRequest $r) => [$r->id => $search->plansFor($r)]),
        ]);
    }

    public function store(Request $request, CreateCommuteRequest $create): RedirectResponse
    {
        // The form takes the fare in taka; everything else uses paisa.
        $rules = ['max_fare' => ['nullable', 'numeric', 'min:1']] + CreateCommuteRequest::rules();
        $data = $request->validate($rules);
        $data['max_fare'] = isset($data['max_fare']) ? (int) round($data['max_fare'] * 100) : null;
        $data['women_only'] = $request->boolean('women_only');

        $create->handle($request->user(), $data);

        return back()->with('success', __('Request posted. Drivers and RideMe can now see the demand on the map.'));
    }

    public function destroy(Request $request, CommuteRequest $commuteRequest): RedirectResponse
    {
        abort_unless($commuteRequest->user_id === $request->user()->id, 403);
        $commuteRequest->update(['status' => 'closed']);

        return back()->with('success', __('Request closed.'));
    }
}
