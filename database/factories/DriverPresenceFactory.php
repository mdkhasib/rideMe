<?php

namespace Database\Factories;

use App\Models\DriverPresence;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverPresence>
 */
class DriverPresenceFactory extends Factory
{
    /** Online in Gulshan, heard from just now. */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'is_online' => true,
            'lat' => 23.7806,
            'lng' => 90.4167,
            'last_seen_at' => now(),
        ];
    }

    public function offline(): static
    {
        return $this->state(fn () => ['is_online' => false]);
    }

    public function at(float $lat, float $lng): static
    {
        return $this->state(fn () => ['lat' => $lat, 'lng' => $lng]);
    }
}
