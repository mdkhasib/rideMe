<?php

namespace App\Models;

class Area extends BaseModel
{
    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function pickupPoints()
    {
        return $this->hasMany(PickupPoint::class);
    }
}
