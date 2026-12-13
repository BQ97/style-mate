<?php

use App\Models\Employee;
use App\Models\Manager;
use App\Models\PaymentAttempt;
use App\Models\PaymentOrder;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

test('database seeding publishes annual store plans in price order without overwriting catalog edits', function () {
    $this->seed(DatabaseSeeder::class);
    $plans = SubscriptionPlan::query()->orderBy('sort_order')->get();

    expect($plans->map(fn (SubscriptionPlan $plan): array => [
        $plan->code,
        $plan->name,
        $plan->duration_label,
        $plan->duration_days,
        $plan->benefits,
        $plan->display_price,
        $plan->currency,
        $plan->status,
    ])->all())->toBe([
        ['store-yearly-99', '门店年费套餐 99 元', '一年', 365, [], '99.00', 'CNY', 'published'],
        ['store-yearly-199', '门店年费套餐 199 元', '一年', 365, [], '199.00', 'CNY', 'published'],
        ['store-yearly-399', '门店年费套餐 399 元', '一年', 365, [], '399.00', 'CNY', 'published'],
        ['store-yearly-599', '门店年费套餐 599 元', '一年', 365, [], '599.00', 'CNY', 'published'],
    ]);

    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/subscription/plans')
        ->assertOk()->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.display_price', '99.00')
        ->assertJsonPath('data.3.display_price', '599.00');

    $plans->first()->update(['display_price' => '88.00', 'status' => 'unpublished']);
    $this->seed(SubscriptionPlanSeeder::class);

    expect($plans->first()->fresh()->display_price)->toBe('88.00')
        ->and(SubscriptionPlan::query()->count())->toBe(4);
});

test('an active member sees only current store workspace and subscription', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $manager->id]);
    ServiceRecord::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['duration_days' => 30, 'status' => 'published']);
    StoreSubscription::factory()->create([
        'store_id' => $store->id,
        'subscription_plan_id' => $plan->id,
        'plan_snapshot' => ['id' => $plan->id, 'name' => $plan->name],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/workspace')
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.store.id', $store->id)
        ->assertJsonPath('data.service_count', 1)
        ->assertJsonPath('data.subscription.status', 'active')
        ->assertJsonPath('data.membership.role', 'store_manager');
    $this->getJson('/api/employee/subscription')->assertOk()
        ->assertJsonPath('data.plan.id', $plan->id);
});

test('employee without a current store gets an empty workspace and cannot read subscription', function () {
    $employee = Employee::factory()->create();

    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/store/workspace')
        ->assertOk()->assertJsonPath('data.store', null)
        ->assertJsonPath('data.membership', null)
        ->assertJsonPath('data.service_count', 0);
    $this->getJson('/api/employee/subscription')->assertOk()->assertJsonPath('ret', 403);
});

test('expired subscription is reported as expired and hidden from another store', function () {
    $manager = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id, 'expires_at' => now()->subDay()]);
    $otherEmployee = Employee::factory()->create();
    $otherStore = Store::factory()->create(['created_by_employee_id' => $otherEmployee->id]);
    StoreMembership::factory()->create(['store_id' => $otherStore->id, 'employee_id' => $otherEmployee->id]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/subscription')
        ->assertOk()->assertJsonPath('data.status', 'expired')
        ->assertJsonPath('data.active', false);
    $this->actingAs($otherEmployee, 'sanctum')->getJson('/api/employee/subscription')
        ->assertOk()->assertJsonPath('data.status', 'none')
        ->assertJsonPath('data.plan', null);
});

test('published purchasable plans only are listed for an active member', function () {
    $manager = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $purchasable = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);
    SubscriptionPlan::factory()->create(['status' => 'draft', 'duration_days' => 30]);
    SubscriptionPlan::factory()->create(['status' => 'published']);

    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/subscription/plans')
        ->assertOk()->assertJsonPath('data.0.id', $purchasable->id)
        ->assertJsonCount(1, 'data');
});

test('administrator can set the numeric subscription term used for purchase', function () {
    $this->actingAs(Manager::factory()->create(), 'sanctum');
    $created = $this->postJson('/api/admin/subscription-plans', [
        'code' => 'monthly', 'name' => '月度套餐', 'duration_label' => '30 天',
        'duration_days' => 30, 'status' => 'published',
    ])->assertOk()->assertJsonPath('data.duration_days', 30);
    $this->patchJson('/api/admin/subscription-plans/'.$created->json('data.id'), [
        'duration_days' => 60,
    ])->assertOk()->assertJsonPath('data.duration_days', 60);
});

test('store manager purchases a plan with simulated payment and renews it once', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $plan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);
    $this->actingAs($manager, 'sanctum');
    $key = (string) Str::uuid();

    $created = $this->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => $key,
    ])->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.status', 'pending');
    $orderId = $created->json('data.id');
    $this->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => $key,
    ])->assertOk()->assertJsonPath('data.id', $orderId);

    $this->postJson("/api/employee/subscription/orders/{$orderId}/simulate-payment", [
        'simulate_success' => true,
    ])->assertOk()->assertJsonPath('data.status', 'paid');
    $this->postJson("/api/employee/subscription/orders/{$orderId}/simulate-payment", [
        'simulate_success' => true,
    ])->assertOk()->assertJsonPath('data.status', 'paid');
    $subscription = StoreSubscription::query()->where('store_id', $store->id)->sole();
    expect($subscription->started_at->diffInDays($subscription->expires_at))->toBe(30.0);
    expect(PaymentAttempt::query()->count())->toBe(1);

    $renewed = $this->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('data.status', 'pending');
    $this->postJson('/api/employee/subscription/orders/'.$renewed->json('data.id').'/simulate-payment', [
        'simulate_success' => true,
    ])->assertOk()->assertJsonPath('data.status', 'paid');
    expect($subscription->started_at->diffInDays($subscription->fresh()->expires_at))->toBe(60.0)
        ->and(StoreSubscription::query()->count())->toBe(1)
        ->and(PaymentOrder::query()->count())->toBe(2);
});

test('simulated payment failure does not activate a subscription and can be retried', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $plan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);
    $this->actingAs($manager, 'sanctum');
    $created = $this->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 200);
    $orderId = $created->json('data.id');

    $this->postJson("/api/employee/subscription/orders/{$orderId}/simulate-payment", [
        'simulate_success' => false,
    ])->assertOk()->assertJsonPath('data.status', 'failed');
    $this->getJson('/api/employee/subscription')->assertOk()->assertJsonPath('data.active', false);
    expect(StoreSubscription::query()->count())->toBe(0);
    $this->postJson("/api/employee/subscription/orders/{$orderId}/simulate-payment", [
        'simulate_success' => true,
    ])->assertOk()->assertJsonPath('data.status', 'paid');
    expect(StoreSubscription::query()->count())->toBe(1);
});

test('subscription purchase rejects ordinary employees and a different active plan', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $plan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);
    $otherPlan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 403);

    StoreSubscription::factory()->create(['store_id' => $store->id, 'subscription_plan_id' => $plan->id]);
    $this->actingAs($manager, 'sanctum')->postJson('/api/employee/subscription/orders', [
        'plan_id' => $otherPlan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->postJson('/api/employee/subscription/demo-activate')->assertOk()->assertJsonPath('ret', 410);
});

test('pending order blocks another purchase and another store cannot read or pay it', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $otherManager = Employee::factory()->create(['role' => 'store_manager']);
    $otherStore = Store::factory()->create(['created_by_employee_id' => $otherManager->id]);
    StoreMembership::factory()->create(['store_id' => $otherStore->id, 'employee_id' => $otherManager->id]);
    $plan = SubscriptionPlan::factory()->create(['status' => 'published', 'duration_days' => 30]);

    $created = $this->actingAs($manager, 'sanctum')->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 200);
    $orderId = $created->json('data.id');
    $this->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($otherManager, 'sanctum')->getJson("/api/employee/subscription/orders/{$orderId}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->postJson("/api/employee/subscription/orders/{$orderId}/simulate-payment", [
        'simulate_success' => true,
    ])->assertOk()->assertJsonPath('ret', 404);
    expect(StoreSubscription::query()->count())->toBe(0);
});

test('published plan without a numeric duration cannot be purchased', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $plan = SubscriptionPlan::factory()->create(['status' => 'published']);

    $this->actingAs($manager, 'sanctum')->postJson('/api/employee/subscription/orders', [
        'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
    ])->assertOk()->assertJsonPath('ret', 422);
    expect(PaymentOrder::query()->count())->toBe(0);
});
