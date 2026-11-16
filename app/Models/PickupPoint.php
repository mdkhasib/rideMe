<?php

namespace App\Models;

use App\Support\Geo;

class PickupPoint extends BaseModel
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    /** The active pickup point closest to a spot on the map. */
    public static function nearestTo(float $lat, float $lng): ?self
    {
        return static::query()->where('is_active', true)->get()
            ->sortBy(fn (self $point) => Geo::distanceKm($lat, $lng, $point->lat, $point->lng))->first();
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }
}
