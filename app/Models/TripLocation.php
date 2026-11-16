<?php

namespace App\Models;

class TripLocation extends BaseModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];
    }
}
