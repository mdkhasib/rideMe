<?php

namespace App\Models;

class VehicleClass extends BaseModel
{
    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }
}
