<?php

namespace App\Services;

use App\Models\RoutePlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class TripGenerator
{
    /** Create the missing trips for a route plan up to a date (default: the booking horizon). */
    public function generate(RoutePlan $plan, ?CarbonInterface $until = null): int
    {
        if ($plan->status !== 'active') {
            return 0;
        }

        $from = today()->max($plan->start_date);
        $until = ($until ? Carbon::parse($until) : today()->addDays((int) config('rideme.trips.horizon_days')))->startOfDay();
        if ($plan->end_date && $plan->end_date->lt($until)) {
            $until = $plan->end_date->copy();
        }

        $existing = $plan->trips()->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip();
        $created = 0;

        for ($date = $from->copy(); $date->lte($until); $date->addDay()) {
            if (! $plan->runsOn($date) || $existing->has($date->toDateString())) {
                continue;
            }

            $departure = Carbon::parse($date->toDateString().' '.$plan->departure_time);
            if ($departure->isPast()) {
                continue;
            }

            $plan->trips()->create([
                'driver_user_id' => $plan->driver_user_id,
                'vehicle_id' => $plan->vehicle_id,
                'date' => $date->toDateString(),
                'departure_at' => $departure,
                'seats_total' => $plan->seats_offered,
            ]);
            $created++;
        }

        return $created;
    }

    public function generateAll(): int
    {
        return RoutePlan::where('status', 'active')->get()->sum(fn (RoutePlan $plan) => $this->generate($plan));
    }
}
