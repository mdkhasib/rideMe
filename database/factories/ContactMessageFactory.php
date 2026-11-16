<?php

namespace Database\Factories;

use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+8801'.fake()->numerify('7########'),
            'email' => fake()->safeEmail(),
            'topic' => fake()->randomElement(ContactMessage::TOPICS),
            'message' => fake()->paragraph(),
        ];
    }
}
