<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RoutePlan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => Subscription::with('routePlan:id,title,service_type,departure_time')->where('user_id', $request->user()->id)->latest()->get()];
    }

    public function store(Request $request, SubscriptionService $service)
    {
        $data = $request->validate([
            'route_plan_id' => ['required', 'exists:route_plans,id'],
            'period' => ['required', 'in:weekly,monthly,yearly'],
            'from_stop_id' => ['required', 'integer'],
            'to_stop_id' => ['required', 'integer'],
            'starts_on' => ['nullable', 'date', 'after_or_equal:today'],
            'auto_renew' => ['nullable', 'boolean'],
        ]);

        $subscription = $service->subscribe(
            $request->user(), RoutePlan::with('stops')->find($data['route_plan_id']), $data['period'],
            $data['from_stop_id'], $data['to_stop_id'], $data['starts_on'] ?? null, (bool) ($data['auto_renew'] ?? false),
        );

        return response()->json(['data' => $subscription->loadCount('bookings')], 201);
    }

    public function show(Request $request, Subscription $subscription)
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        return ['data' => $subscription->load(['routePlan:id,title,service_type,departure_time', 'bookings' => fn ($q) => $q->with('trip:id,date,departure_at,status')->orderBy('id')])];
    }

    public function skip(Request $request, Subscription $subscription, Booking $booking, SubscriptionService $service)
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        return ['data' => $service->skip($subscription, $booking)];
    }

    public function cancel(Request $request, Subscription $subscription, SubscriptionService $service)
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        return ['data' => $service->cancel($subscription)];
    }
}
