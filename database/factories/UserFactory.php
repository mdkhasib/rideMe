<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** The hashed password shared by factory users, computed once. */
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'phone' => '+8801'.fake()->unique()->numerify('7########'),
            'phone_verified_at' => now(),
            'name' => fake()->name(),
            'gender' => fake()->randomElement(['male', 'female']),
            'password' => static::$password ??= Hash::make('password'),
        ];
    }

    public function suspended(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->status = UserStatus::Suspended;
            $user->save();
        });
    }

    /** Give the user one or more roles (seeded by RoleSeeder). */
    public function withRoles(string ...$roles): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($roles));
    }
}
