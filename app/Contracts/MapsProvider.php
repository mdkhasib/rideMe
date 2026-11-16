<?php

namespace App\Contracts;

interface MapsProvider
{
    /** Road distance in kilometres between two points. */
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float;
}
