<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreMembership>
 */
class StoreMembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'employee_id' => Employee::factory(),
            'name' => fake()->name(),
            'status' => 'active',
            'reviewed_by_employee_id' => null,
            'reviewed_at' => null,
        ];
    }
}
