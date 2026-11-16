<?php

namespace App\Models;

class VehicleCategory extends BaseModel
{
    protected function casts(): array
    {
        return ['requires_licence' => 'boolean', 'carries_passengers' => 'boolean', 'seat_selection' => 'boolean'];
    }

    public function classes()
    {
        return $this->hasMany(VehicleClass::class);
    }
}
