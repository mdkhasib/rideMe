<?php

namespace Database\Factories;

use App\Models\CommuteRequest;
use App\Models\DemandAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemandAssignment>
 */
class DemandAssignmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'commute_request_id' => CommuteRequest::query()->value('id'),
            'driver_user_id' => User::factory(),
        ];
    }
}
