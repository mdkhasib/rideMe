<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\RoutePlan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(
        private FareService $fares, private WalletService $wallets,
        private BookingService $bookings, private TripGenerator $generator,
    ) {}

    /** Buy a weekly, monthly or yearly plan: pays once and reserves the seat on every trip in the period. */
    public function subscribe(User $user, RoutePlan $plan, string $period, int $fromStopId, int $toStopId, ?string $startsOn = null, bool $autoRenew = false): Subscription
    {
        $base = $plan->priceFor($period);
        Fail::unless($plan->status === 'active' && $base, 'period', "This route does not offer a {$period} plan.");

        $from = $plan->stops->firstWhere('id', $fromStopId);
        $to = $plan->stops->firstWhere('id', $toStopId);
        Fail::unless($from && $to && $from->sequence < $to->sequence, 'from_stop_id', 'Choose a pickup stop that comes before the drop stop.');

        $start = $startsOn ? Carbon::parse($startsOn)->startOfDay() : today();
        Fail::unless($start->gte(today()), 'starts_on', 'The start date cannot be in the past.');
        $end = $start->copy()->addDays(config("rideme.plan_days.$period") - 1);

        $overlap = Subscription::where('user_id', $user->id)->where('route_plan_id', $plan->id)->where('status', 'active')
            ->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->exists();
        Fail::unless(! $overlap, 'period', 'You already have a plan on this route for these dates.');

        $price = (int) round($base * $this->fares->segmentFare($plan, $from, $to) / $plan->fare_per_seat);

        return DB::transaction(function () use ($user, $plan, $period, $from, $to, $start, $end, $price, $autoRenew) {
            $this->generator->generate($plan, $end);

            $trips = $plan->trips()->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)
                ->whereIn('status', ['scheduled', 'confirmed'])->where('departure_at', '>', now())->orderBy('date')->get();
            Fail::unless($trips->isNotEmpty(), 'period', 'There are no trips on this route in that period.');

            $subscription = Subscription::create([
                'user_id' => $user->id, 'route_plan_id' => $plan->id,
                'from_stop_id' => $from->id, 'to_stop_id' => $to->id,
                'period' => $period, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(),
                'price' => $price, 'per_trip_value' => intdiv($price, $trips->count()), 'auto_renew' => $autoRenew,
            ]);

            $this->wallets->debit($user, $price, 'subscription_payment', $subscription, ucfirst($period).' plan');

            foreach ($trips as $trip) {
                $this->bookings->book($user, $trip, $from->id, $to->id, 1, [], 'subscription', 0, $subscription);
            }

            return $subscription;
        });
    }

    /** Give up the seat for one day and get that day's value back, within the allowed number of skips. */
    public function skip(Subscription $subscription, Booking $booking): Booking
    {
        Fail::unless($subscription->status === 'active' && $booking->subscription_id === $subscription->id && $booking->status === 'confirmed', 'booking', 'This day cannot be skipped.');

        $cutoff = (int) config('rideme.subscription.skip_cutoff_hours');
        Fail::unless($booking->trip->departure_at->gt(now()->addHours($cutoff)), 'booking', "A day must be skipped at least {$cutoff} hours before departure.");

        $max = (int) config("rideme.subscription.max_skips.{$subscription->period}");
        Fail::unless($subscription->skips_used < $max, 'booking', "This plan allows {$max} skipped days.");

        return DB::transaction(function () use ($subscription, $booking) {
            $subscription->increment('skips_used');

            return $this->bookings->release($booking, 'passenger', $subscription->per_trip_value);
        });
    }

    /** Stop the plan and refund the unused days, less the cancellation fee. */
    public function cancel(Subscription $subscription): Subscription
    {
        Fail::unless($subscription->status === 'active', 'subscription', 'This plan is not active.');

        return DB::transaction(function () use ($subscription) {
            $future = $subscription->bookings()->where('status', 'confirmed')
                ->whereHas('trip', fn ($q) => $q->where('departure_at', '>', now()))->get();

            foreach ($future as $booking) {
                $this->bookings->release($booking, 'passenger', 0);
            }

            $unused = $future->count() * $subscription->per_trip_value;
            $refund = (int) floor($unused * (100 - config('rideme.subscription.cancel_fee_percent')) / 100);
            $this->wallets->credit($subscription->user, $refund, 'subscription_refund', $subscription, 'Plan cancelled');

            $subscription->update(['status' => 'cancelled', 'auto_renew' => false]);

            return $subscription;
        });
    }

    /**
     * Close plans that have ended; renew the ones set to auto-renew when the wallet can pay.
     *
     * @return array{expired:int,renewed:int}
     */
    public function processEnded(): array
    {
        $result = ['expired' => 0, 'renewed' => 0];

        foreach (Subscription::with('user', 'routePlan.stops')->where('status', 'active')->whereDate('ends_on', '<', today())->get() as $old) {
            $old->update(['status' => 'expired']);
            $result['expired']++;

            if (! $old->auto_renew) {
                continue;
            }

            try {
                $this->subscribe($old->user, $old->routePlan, $old->period, $old->from_stop_id, $old->to_stop_id, today()->toDateString(), true);
                $result['renewed']++;
                Notifier::send($old->user, 'subscription.renewed', 'Plan renewed', 'Your plan was renewed from your wallet.');
            } catch (ValidationException $e) {
                Notifier::send($old->user, 'subscription.renewal_failed', 'Plan not renewed', collect($e->errors())->flatten()->first());
            }
        }

        return $result;
    }
}
