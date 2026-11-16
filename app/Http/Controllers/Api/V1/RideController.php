<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RideResource;
use App\Models\RideRequest;
use App\Services\MapDataService;
use App\Services\RideDispatchService;
use App\Services\RidePricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** On-demand rides, from the passenger's side. */
class RideController extends Controller
{
    /** @return array<string, list<string>> */
    public static function placeRules(): array
    {
        return [
            'pickup_lat' => ['required', 'numeric', 'between:20.5,26.7'],
            'pickup_lng' => ['required', 'numeric', 'between:88,92.8'],
            'dropoff_lat' => ['required', 'numeric', 'between:20.5,26.7'],
            'dropoff_lng' => ['required', 'numeric', 'between:88,92.8'],
        ];
    }

    /** Fare for every vehicle type between two points, before asking for a ride. */
    public function estimate(Request $request, RidePricingService $pricing): array
    {
        $data = $request->validate(self::placeRules());

        return ['data' => $pricing->quoteAll($data['pickup_lat'], $data['pickup_lng'], $data['dropoff_lat'], $data['dropoff_lng'])];
    }

    public function store(Request $request, RideDispatchService $rides): JsonResponse
    {
        $data = $request->validate(self::placeRules() + [
            'vehicle_category_id' => ['required', 'exists:vehicle_categories,id'],
            'pickup_label' => ['nullable', 'string', 'max:150'],
            'dropoff_label' => ['nullable', 'string', 'max:150'],
            'payment_method' => ['required', 'in:wallet,cash'],
        ]);

        return (new RideResource($rides->request($request->user(), $data)))->response()->setStatusCode(201);
    }

    /** The ride in progress, or null. The app polls this while waiting for a driver. */
    public function current(Request $request, RideDispatchService $rides): array
    {
        $ride = $rides->currentRideOfPassenger($request->user());
        if ($ride) {
            $rides->continueSearch($ride);
            $ride = $rides->currentRideOfPassenger($request->user());
        }

        return ['data' => $ride ? (new RideResource($ride))->resolve($request) : null];
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(RideRequest::where('passenger_id', $request->user()->id)->latest('id')->cursorPaginate(20));
    }

    public function show(Request $request, RideRequest $ride, RideDispatchService $rides): RideResource
    {
        abort_unless(in_array($request->user()->id, [$ride->passenger_id, $ride->driver_id], true), 403);

        // Polling keeps a searching ride moving even if the scheduler is not running.
        $rides->continueSearch($ride);

        return new RideResource($ride->refresh());
    }

    public function cancel(Request $request, RideRequest $ride, RideDispatchService $rides): RideResource
    {
        return new RideResource($rides->cancelByPassenger($request->user(), $ride));
    }

    public function rate(Request $request, RideRequest $ride, RideDispatchService $rides): JsonResponse
    {
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $rides->rate($request->user(), $ride, $data['stars'], $data['comment'] ?? null)], 201);
    }

    /** Pins for the map: posted routes, passenger demand and drivers online. No identities. */
    public function map(MapDataService $map): array
    {
        return ['data' => $map->publicData()];
    }
}
