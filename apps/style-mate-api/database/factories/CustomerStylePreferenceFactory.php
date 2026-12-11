<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerStylePreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerStylePreference>
 */
class CustomerStylePreferenceFactory extends Factory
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
            'occasions' => [],
            'styles' => [],
            'preferred_colors' => [],
            'avoided_colors' => [],
            'seasons' => [],
            'budget_max' => null,
            'size_preferences' => [],
        ];
    }
}
