<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\ServiceRecord;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceRecord>
 */
class ServiceRecordFactory extends Factory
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
            'created_by_employee_id' => Employee::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => null,
            'needs' => fake()->sentence(),
        ];
    }
}
