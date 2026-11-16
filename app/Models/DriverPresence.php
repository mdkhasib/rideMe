<?php

namespace App\Models;

use Database\Factories\DriverPresenceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Whether a driver is taking on-demand rides right now, and where they last were. */
class DriverPresence extends BaseModel
{
    /** @use HasFactory<DriverPresenceFactory> */
    use HasFactory;

    /** A driver who has not reported a position for this long is treated as offline. */
    public const STALE_AFTER_SECONDS = 120;

    protected function casts(): array
    {
        return ['is_online' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'last_seen_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Online and heard from recently. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_online', true)
            ->whereNotNull('lat')
            ->where('last_seen_at', '>=', now()->subSeconds(self::STALE_AFTER_SECONDS));
    }
}
