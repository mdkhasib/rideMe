<?php

namespace Database\Factories;

use App\Models\RideRequest;
use App\Models\User;
use App\Models\VehicleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RideRequest>
 */
class RideRequestFactory extends Factory
{
    /** A bike ride from Gulshan 1 to Banani, paid in cash, still looking for a driver. */
    public function definition(): array
    {
        return [
            'passenger_id' => User::factory(),
            'vehicle_category_id' => VehicleCategory::where('slug', 'bike')->value('id'),
            'pickup_label' => 'Gulshan 1 Circle', 'pickup_lat' => 23.7806, 'pickup_lng' => 90.4167,
            'dropoff_label' => 'Banani Road 11', 'dropoff_lat' => 23.7937, 'dropoff_lng' => 90.4066,
            'distance_km' => 2.5, 'fare_estimate' => 6000,
            'payment_method' => 'cash', 'payment_status' => 'due',
            'start_code' => '4821', 'search_expires_at' => now()->addMinutes(2),
        ];
    }

    public function car(): static
    {
        return $this->state(fn () => ['vehicle_category_id' => VehicleCategory::where('slug', 'car')->value('id')]);
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
