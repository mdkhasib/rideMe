<?php

namespace App\Models;

class TripStopArrival extends BaseModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime'];
    }
}
