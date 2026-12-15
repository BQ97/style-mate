<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'created_by_employee_id' => null,
            'store_id' => null,
            'image_ref' => 'subjects/customer.png',
            'status' => 'pending',
            'pose' => null,
            'framing' => null,
            'background' => null,
            'current_clothing' => null,
            'appearance_gender' => null,
            'subject_analysis_task_id' => null,
        ];
    }
}
