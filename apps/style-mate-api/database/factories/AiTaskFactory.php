<?php

namespace Database\Factories;

use App\Models\AiTask;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTask>
 */
class AiTaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by_employee_id' => null,
            'created_by_customer_id' => Customer::factory(),
            'store_id' => null,
            'task_type' => 'recognition',
            'status' => 'pending',
            'is_simulated' => false,
            'input' => ['source' => 'factory'],
            'result' => null,
            'error_message' => null,
        ];
    }
}
