<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RoutePlan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Weekly, monthly and yearly seat plans. */
class PlanController extends Controller
{
    public function index(Request $request): View
    {
        return view('app.plans.index', [
            'subscriptions' => Subscription::with([
                'routePlan:id,title,service_type,departure_time', 'fromStop.pickupPoint:id,name', 'toStop.pickupPoint:id,name',
                'bookings' => fn ($q) => $q->with('trip:id,date,departure_at,status')->orderBy('id'),
            ])->where('user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function store(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'route_plan_id' => ['required', 'exists:route_plans,id'],
            'period' => ['required', 'in:weekly,monthly,yearly'],
            'from_stop_id' => ['required', 'integer'],
            'to_stop_id' => ['required', 'integer'],
            'starts_on' => ['nullable', 'date', 'after_or_equal:today'],
            'auto_renew' => ['nullable', 'boolean'],
        ]);

        $subscriptions->subscribe(
            $request->user(), RoutePlan::with('stops')->find($data['route_plan_id']), $data['period'],
            $data['from_stop_id'], $data['to_stop_id'], $data['starts_on'] ?? null, $request->boolean('auto_renew'),
        );

        return redirect()->route('app.plans.index')->with('success', __('Your plan is active and your seat is reserved for every trip.'));
    }

    public function skip(Request $request, Subscription $subscription, Booking $booking, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        $subscriptions->skip($subscription, $booking);

        return back()->with('success', __('Day skipped. Its value is back in your wallet.'));
    }

    public function cancel(Request $request, Subscription $subscription, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        $subscriptions->cancel($subscription);

        return back()->with('success', __('Plan cancelled. The unused days were refunded, less the cancellation fee.'));
    }
}
