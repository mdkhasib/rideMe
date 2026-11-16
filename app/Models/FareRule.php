<?php

namespace App\Models;

class FareRule extends BaseModel
{
    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d'];
    }

    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function vehicleClass()
    {
        return $this->belongsTo(VehicleClass::class, 'vehicle_class_id');
    }
}
