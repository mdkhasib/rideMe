<?php

namespace Database\Factories;

use App\Models\RidePricing;
use App\Models\VehicleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RidePricing>
 */
class RidePricingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_category_id' => VehicleCategory::where('slug', 'bike')->value('id'),
            'base_fare' => 3000,
            'per_km' => 1200,
            'minimum_fare' => 5000,
            'cancellation_fee' => 2000,
        ];
    }

    public function car(): static
    {
        return $this->state(fn () => [
            'vehicle_category_id' => VehicleCategory::where('slug', 'car')->value('id'),
            'base_fare' => 6000, 'per_km' => 2800, 'minimum_fare' => 10000, 'cancellation_fee' => 5000,
        ]);
    }
}
