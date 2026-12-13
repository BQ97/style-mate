<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreSubscription>
 */
class StoreSubscriptionFactory extends Factory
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
            'subscription_plan_id' => SubscriptionPlan::factory()->state([
                'name' => '基础套餐',
                'status' => 'published',
                'duration_days' => 30,
                'display_price' => '0.00',
                'benefits' => [],
            ]),
            'plan_snapshot' => ['name' => '基础套餐', 'benefits' => [], 'duration_days' => 30, 'display_price' => '0.00', 'currency' => 'CNY'],
            'started_at' => now(),
            'expires_at' => now()->addDays(30),
        ];
    }
}
