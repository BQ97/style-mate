<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\PaymentAttempt;
use App\Models\PaymentOrder;
use App\Models\Store;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('only active administrators may inspect payment orders', function () {
    $this->getJson('/api/admin/payment-orders')->assertOk()->assertJsonPath('ret', 401);

    foreach ([Customer::factory()->create(), Employee::factory()->create()] as $actor) {
        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/admin/payment-orders')
            ->assertOk()
            ->assertJsonPath('ret', 403);
    }

    $this->actingAs(Manager::factory()->create(), 'sanctum')
        ->getJson('/api/admin/payment-orders')
        ->assertOk()
        ->assertJsonPath('ret', 200);
});

test('administrators can filter paginated subscription orders and inspect the latest attempt', function () {
    $store = Store::factory()->create(['name' => 'Style Mate 门店']);
    $employee = Employee::factory()->create(['name' => '店长', 'nickname' => '小李']);
    $paid = PaymentOrder::factory()->create([
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'status' => 'paid',
        'snapshot' => ['name' => '年度套餐'],
    ]);
    PaymentAttempt::factory()->create([
        'payment_order_id' => $paid->id,
        'attempt_number' => 1,
        'status' => 'failed',
    ]);
    $latestAttempt = PaymentAttempt::factory()->create([
        'payment_order_id' => $paid->id,
        'attempt_number' => 2,
        'status' => 'succeeded',
        'error_code' => null,
    ]);
    PaymentOrder::factory()->create(['status' => 'pending']);
    PaymentOrder::factory()->create(['business_type' => 'unrelated']);

    $this->actingAs(Manager::factory()->create(), 'sanctum')
        ->getJson("/api/admin/payment-orders?store_id={$store->id}&status=paid&per_page=1")
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $paid->id)
        ->assertJsonPath('data.data.0.store.name', 'Style Mate 门店')
        ->assertJsonPath('data.data.0.created_by_employee.nickname', '小李')
        ->assertJsonPath('data.data.0.latest_attempt.id', $latestAttempt->id)
        ->assertJsonPath('data.data.0.latest_attempt.status', 'succeeded')
        ->assertJsonPath('data.data.0.attempts_count', 2);

    $this->getJson("/api/admin/payment-orders?order_id={$paid->id}")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $paid->id);
});

test('payment order filters reject invalid values', function () {
    $this->actingAs(Manager::factory()->create(), 'sanctum');

    foreach (['status=unknown', 'store_id=0', 'order_id=bad'] as $query) {
        $this->getJson("/api/admin/payment-orders?{$query}")
            ->assertOk()
            ->assertJsonPath('ret', 422);
    }
});
