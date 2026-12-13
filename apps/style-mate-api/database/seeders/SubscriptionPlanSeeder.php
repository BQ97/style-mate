<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach ([
            ['code' => 'store-yearly-99', 'name' => '门店年费套餐 99 元', 'display_price' => '99.00', 'sort_order' => 1],
            ['code' => 'store-yearly-199', 'name' => '门店年费套餐 199 元', 'display_price' => '199.00', 'sort_order' => 2],
            ['code' => 'store-yearly-399', 'name' => '门店年费套餐 399 元', 'display_price' => '399.00', 'sort_order' => 3],
            ['code' => 'store-yearly-599', 'name' => '门店年费套餐 599 元', 'display_price' => '599.00', 'sort_order' => 4],
        ] as $plan) {
            SubscriptionPlan::query()->firstOrCreate(
                ['code' => $plan['code']],
                [
                    ...$plan,
                    'duration_label' => '一年',
                    'duration_days' => 365,
                    'benefits' => [],
                    'currency' => 'CNY',
                    'status' => 'published',
                    'published_at' => now(),
                ],
            );
        }
    }
}
