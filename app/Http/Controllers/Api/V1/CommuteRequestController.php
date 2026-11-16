<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Commute\CreateCommuteRequest;
use App\Http\Controllers\Controller;
use App\Models\CommuteRequest;
use App\Services\SearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommuteRequestController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => CommuteRequest::with('originArea:id,name', 'destinationArea:id,name')->where('user_id', $request->user()->id)->latest()->get()];
    }

    public function store(Request $request, CreateCommuteRequest $create)
    {
        $commute = $create->handle($request->user(), $request->validate(CreateCommuteRequest::rules()));

        return response()->json(['data' => $commute], 201);
    }

    public function destroy(Request $request, CommuteRequest $commuteRequest)
    {
        abort_unless($commuteRequest->user_id === $request->user()->id, 403);
        $commuteRequest->update(['status' => 'closed']);

        return response()->noContent();
    }

    /** Route plans that suit this request. */
    public function matches(Request $request, CommuteRequest $commuteRequest, SearchService $search)
    {
        abort_unless($commuteRequest->user_id === $request->user()->id, 403);

        return ['data' => $search->plansFor($commuteRequest)];
    }

    /** Demand map for drivers: how many people want each trip. Counts only, never who. */
    public function demand(Request $request)
    {
        $rows = CommuteRequest::query()
            ->join('areas as o', 'o.id', '=', 'commute_requests.origin_area_id')
            ->join('areas as d', 'd.id', '=', 'commute_requests.destination_area_id')
            ->where('commute_requests.status', 'open')
            ->when($request->integer('origin_area_id'), fn ($q, $id) => $q->where('origin_area_id', $id))
            ->when($request->integer('destination_area_id'), fn ($q, $id) => $q->where('destination_area_id', $id))
            ->groupBy('origin_area_id', 'destination_area_id', 'o.name', 'd.name', 'arrive_by')
            ->orderByDesc('people')
            ->get([
                'origin_area_id', 'destination_area_id', 'o.name as origin', 'd.name as destination', 'arrive_by',
                DB::raw('count(*) as people'), DB::raw('avg(max_fare) as average_max_fare'),
            ]);

        return ['data' => $rows->map(fn ($r) => [
            'origin_area_id' => $r->origin_area_id, 'origin' => $r->origin,
            'destination_area_id' => $r->destination_area_id, 'destination' => $r->destination,
            'arrive_by' => substr($r->arrive_by, 0, 5), 'people' => (int) $r->people,
            'average_max_fare' => $r->average_max_fare ? (int) round($r->average_max_fare) : null,
        ])];
    }
}
