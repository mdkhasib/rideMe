<?php

namespace App\Models;

class CommuteRequest extends BaseModel
{
    protected function casts(): array
    {
        return [
            'days_of_week' => 'array', 'women_only' => 'boolean',
            'origin_lat' => 'float', 'origin_lng' => 'float', 'destination_lat' => 'float', 'destination_lng' => 'float',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public const PURPOSES = ['office', 'school', 'university', 'other'];

    public function originArea()
    {
        return $this->belongsTo(Area::class, 'origin_area_id');
    }

    public function assignments()
    {
        return $this->hasMany(DemandAssignment::class);
    }

    public function destinationArea()
    {
        return $this->belongsTo(Area::class, 'destination_area_id');
    }
}
