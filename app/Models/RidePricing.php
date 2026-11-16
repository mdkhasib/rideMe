<?php

namespace App\Models;

use Database\Factories\RidePricingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Admin-controlled price list for on-demand rides, one row per vehicle type. */
class RidePricing extends BaseModel
{
    /** @use HasFactory<RidePricingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'surge_multiplier' => 'float', 'search_radius_km' => 'float'];
    }

    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }
}
