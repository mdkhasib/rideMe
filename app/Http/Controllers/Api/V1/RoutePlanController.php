<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RoutePlan;
use App\Services\RoutePlanService;
use App\Services\TripGenerator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoutePlanController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => RoutePlan::with('stops.pickupPoint:id,name', 'vehicle:id,plate,model', 'driver:id,name')->where('owner_user_id', $request->user()->id)->latest()->get()];
    }

    public function store(Request $request, RoutePlanService $service)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'driver_user_id' => ['nullable', 'integer'],
            'service_type' => ['required', Rule::in(['commute', 'bus', 'intercity'])],
            'title' => ['nullable', 'string', 'max:150'],
            'stops' => ['required', 'array', 'min:2', 'max:30'],
            'stops.*.pickup_point_id' => ['required', 'integer', 'distinct'],
            'stops.*.offset_minutes' => ['nullable', 'integer', 'min:0', 'max:2880'],
            'days_of_week' => ['required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'between:1,7'],
            'start_date' => ['nullable', 'date', 'after_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'departure_time' => ['required', 'date_format:H:i'],
            'arrival_window_minutes' => ['nullable', 'integer', 'between:5,120'],
            'seats_offered' => ['required', 'integer', 'min:1'],
            'fare_per_seat' => ['required', 'integer', 'min:1'],
            'min_seats_to_confirm' => ['nullable', 'integer', 'min:1', 'lte:seats_offered'],
            'women_only' => ['nullable', 'boolean'],
            'weekly_price' => ['nullable', 'integer', 'min:1'],
            'monthly_price' => ['nullable', 'integer', 'min:1'],
            'yearly_price' => ['nullable', 'integer', 'min:1'],
            'luggage_kg_included' => ['nullable', 'integer', 'min:0', 'max:100'],
            'extra_luggage_fee_per_kg' => ['nullable', 'integer', 'min:0'],
            'demand_assignment_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $service->create($request->user(), $data)], 201);
    }

    public function show(Request $request, RoutePlan $routePlan)
    {
        abort_unless($routePlan->isManagedBy($request->user()), 403);

        return ['data' => $routePlan->load('stops.pickupPoint', 'vehicle', 'driver:id,name,phone')->loadCount('subscriptions')];
    }

    /** Pausing stops new trips being created; trips already on sale still run. */
    public function pause(Request $request, RoutePlan $routePlan)
    {
        abort_unless($routePlan->isManagedBy($request->user()), 403);
        $routePlan->update(['status' => 'paused']);

        return ['data' => $routePlan];
    }

    public function resume(Request $request, RoutePlan $routePlan, TripGenerator $generator)
    {
        abort_unless($routePlan->isManagedBy($request->user()), 403);
        $routePlan->update(['status' => 'active']);
        $generator->generate($routePlan);

        return ['data' => $routePlan];
    }
}
