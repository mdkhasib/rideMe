<?php

namespace Database\Factories;

use App\Models\RideOffer;
use App\Models\RideRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RideOffer>
 */
class RideOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ride_request_id' => RideRequest::factory(),
            'driver_id' => User::factory(),
            'distance_km' => 1.2,
            'expires_at' => now()->addSeconds(30),
        ];
    }
}
