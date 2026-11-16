<?php

namespace App\Services;

use App\Models\CommissionRule;
use App\Models\FareRule;
use App\Models\RoutePlan;
use App\Models\RouteStop;
use App\Models\Vehicle;

class FareService
{
    /** The most specific rule in force today for this vehicle, service and driver type. */
    public function ruleFor(Vehicle $vehicle, string $service, ?string $driverType = null): ?FareRule
    {
        return FareRule::query()
            ->where('vehicle_category_id', $vehicle->vehicle_category_id)
            ->where('service_type', $service)
            ->whereDate('effective_from', '<=', today())
            ->where(fn ($q) => $q->whereNull('vehicle_class_id')->orWhere('vehicle_class_id', $vehicle->vehicle_class_id))
            ->where(fn ($q) => $q->whereNull('driver_type')->orWhere('driver_type', $driverType))
            ->orderByRaw('driver_type is null')
            ->orderByRaw('vehicle_class_id is null')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /** @return array{0:int,1:int} allowed fare range for the whole route, in paisa */
    public function seatFareRange(Vehicle $vehicle, string $service, ?string $driverType, float $km): array
    {
        $rule = $this->ruleFor($vehicle, $service, $driverType);
        Fail::unless($rule && $rule->max_per_km, 'fare_per_seat', 'No fare limits are set for this vehicle and service.');

        return [(int) ceil($rule->min_per_km * $km), (int) floor($rule->max_per_km * $km)];
    }

    public function assertSeatFare(Vehicle $vehicle, string $service, ?string $driverType, int $fare, float $km): void
    {
        [$min, $max] = $this->seatFareRange($vehicle, $service, $driverType, $km);

        if ($fare < $min || $fare > $max) {
            Fail::with('fare_per_seat', "The fare must be between {$min} and {$max} paisa for this route.");
        }
    }

    /** A plan price may not exceed the single-day total and may not discount more than the admin limit. */
    public function assertPlanPrice(string $period, int $price, int $farePerSeat, int $daysPerWeek): void
    {
        $weeks = ['weekly' => 1, 'monthly' => 4, 'yearly' => 52][$period];
        $full = $farePerSeat * $daysPerWeek * $weeks;
        $floor = (int) floor($full * (100 - config("rideme.plan_max_discount.$period")) / 100);

        if ($price < $floor || $price > $full) {
            Fail::with("{$period}_price", "The {$period} price must be between {$floor} and {$full} paisa.");
        }
    }

    public function assertRentalPrices(Vehicle $vehicle, int $perHour, int $perDay): void
    {
        $rule = $this->ruleFor($vehicle, 'rental');
        Fail::unless((bool) $rule, 'price_per_hour', 'No rental price limits are set for this vehicle type.');

        if ($perHour < $rule->min_per_hour || $perHour > $rule->max_per_hour) {
            Fail::with('price_per_hour', "The hourly price must be between {$rule->min_per_hour} and {$rule->max_per_hour} paisa.");
        }
        if ($perDay < $rule->min_per_day || $perDay > $rule->max_per_day) {
            Fail::with('price_per_day', "The daily price must be between {$rule->min_per_day} and {$rule->max_per_day} paisa.");
        }
    }

    /** Fare for one seat between two stops: the share of the full fare for the distance travelled. */
    public function segmentFare(RoutePlan $plan, RouteStop $from, RouteStop $to): int
    {
        $km = $to->distance_from_start_km - $from->distance_from_start_km;

        if ($plan->distance_km <= 0 || $km >= $plan->distance_km) {
            return (int) $plan->fare_per_seat;
        }

        return max(1, (int) round($plan->fare_per_seat * $km / $plan->distance_km));
    }

    public function commission(string $service, int $amount): int
    {
        $percent = CommissionRule::where('service_type', $service)->value('percent')
            ?? config('rideme.commission.default_percent');

        return (int) round($amount * $percent / 100);
    }
}
