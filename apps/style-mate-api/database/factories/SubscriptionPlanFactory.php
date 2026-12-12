<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('plan-########'),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'duration_label' => '一年',
            'benefits' => ['展示权益'],
            'display_price' => '99.00',
            'currency' => 'CNY',
            'sort_order' => 0,
            'status' => 'draft',
        ];
    }
}
