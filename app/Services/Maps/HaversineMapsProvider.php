<?php

namespace App\Services\Maps;

use App\Contracts\MapsProvider;

/**
 * Estimates road distance as straight-line distance times a road factor.
 * Needs no outside service; replace with a routing API for exact distances.
 */
class HaversineMapsProvider implements MapsProvider
{
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)) * (float) config('rideme.trips.road_factor');
    }
}
