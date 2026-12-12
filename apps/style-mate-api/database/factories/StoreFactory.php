<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'created_by_employee_id' => Employee::factory(),
            'manager_employee_id' => fn (array $attributes) => $attributes['created_by_employee_id'],
        ];
    }
}
