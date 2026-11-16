<?php

namespace App\Models;

class RouteStop extends BaseModel
{
    protected function casts(): array
    {
        return ['distance_from_start_km' => 'float'];
    }

    public function routePlan()
    {
        return $this->belongsTo(RoutePlan::class);
    }

    public function pickupPoint()
    {
        return $this->belongsTo(PickupPoint::class);
    }
}
