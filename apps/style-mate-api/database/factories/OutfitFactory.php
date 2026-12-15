<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Outfit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Outfit>
 */
class OutfitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => null,
            'customer_id' => Customer::factory(),
            'created_by_employee_id' => null,
            'created_by_customer_id' => fn (array $attributes) => $attributes['customer_id'],
            'service_id' => null,
            'status' => 'draft',
            'title' => fake()->sentence(3),
            'conditions' => ['occasion' => 'casual'],
            'plan_gender' => 'male',
            'description' => fake()->paragraph(),
            'claim_id' => null,
        ];
    }
}
