<?php

namespace App\Support;

/** Small map helpers. Coordinates are decimal degrees. */
class Geo
{
    /** Straight-line distance in kilometres. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Latitude and longitude half-widths of a box that holds every point within a radius.
     *
     * @return array{0: float, 1: float}
     */
    public static function boxDegrees(float $lat, float $radiusKm): array
    {
        $latDegrees = $radiusKm / 111;

        return [$latDegrees, $latDegrees / max(0.2, cos(deg2rad($lat)))];
    }
}
