<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\SubscriptionPlan;
use App\Support\SubscriptionManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StoreSubscriptionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(SubscriptionManager $subscriptions): void
    {
        $manager = Employee::factory()->create(['role' => 'store_manager']);
        $store = Store::factory()->create([
            'created_by_employee_id' => $manager->id,
            'manager_employee_id' => $manager->id,
        ]);
        StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
        $plan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);
        [, $order] = $subscriptions->createOrder($manager, $store->id, $plan->id, (string) Str::uuid());
        $subscriptions->pay($store->id, $order['id'], true);
    }
}
