<?php

namespace App\Models;

use Carbon\CarbonInterface;

class RoutePlan extends BaseModel
{
    protected function casts(): array
    {
        return [
            'days_of_week' => 'array', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d',
            'women_only' => 'boolean', 'distance_km' => 'float',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function fleet()
    {
        return $this->belongsTo(Fleet::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function stops()
    {
        return $this->hasMany(RouteStop::class)->orderBy('sequence');
    }

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function isManagedBy(User $user): bool
    {
        return $this->owner_user_id === $user->id;
    }

    public function priceFor(string $period): ?int
    {
        return $this->{$period.'_price'};
    }

    public function runsOn(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return in_array($date->dayOfWeekIso, array_map('intval', $this->days_of_week ?? []), true)
            && $day >= $this->start_date->toDateString()
            && (! $this->end_date || $day <= $this->end_date->toDateString());
    }

    /**
     * The stops as plain points for the map, with clock times when a departure is given.
     *
     * @return list<array{id: int, name: string, lat: float, lng: float, time: ?string}>
     */
    public function mapStops(?CarbonInterface $departure = null): array
    {
        return $this->stops->map(fn (RouteStop $stop): array => [
            'id' => $stop->id,
            'name' => $stop->pickupPoint->name,
            'lat' => $stop->pickupPoint->lat,
            'lng' => $stop->pickupPoint->lng,
            'time' => $departure?->copy()->addMinutes($stop->offset_minutes)->format('g:i A'),
        ])->values()->all();
    }
}
