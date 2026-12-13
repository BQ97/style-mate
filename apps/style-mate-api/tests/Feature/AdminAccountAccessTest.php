<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('admin can inspect minimal account summaries and disabling an account revokes its API access', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create([
        'name' => 'Alice Customer',
        'mobile' => '13800001111',
        'last_login_at' => '2026-12-13 12:00:00',
    ]);
    $employee = Employee::factory()->create([
        'name' => 'Bob Employee',
        'mobile' => '13800002222',
        'last_login_at' => '2026-12-13 12:30:00',
    ]);
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/customers?keyword=Alice')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.mobile', '13800001111')
        ->assertJsonPath('data.data.0.last_login_at', '2026-12-13T12:00:00.000000Z')
        ->assertJsonMissingPath('data.data.0.mini_openid');
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/customers/{$customer->id}")
        ->assertOk()->assertJsonPath('data.claim_summary.total', 0);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/employees?keyword=Bob')
        ->assertOk()->assertJsonPath('data.data.0.store.id', $store->id)
        ->assertJsonPath('data.data.0.mobile', '13800002222')
        ->assertJsonPath('data.data.0.last_login_at', '2026-12-13T12:30:00.000000Z')
        ->assertJsonMissingPath('data.data.0.mini_openid');
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/employees/{$employee->id}")
        ->assertOk()->assertJsonPath('data.stores.0.store.id', $store->id);

    $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/customers/{$customer->id}/status", ['status' => 'disabled'])
        ->assertOk()->assertJsonPath('data.status', 'disabled');
    $this->actingAs($customer->refresh(), 'sanctum')->getJson('/api/customer/system/profile')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/employees/{$employee->id}/status", ['status' => 'disabled'])
        ->assertOk()->assertJsonPath('data.status', 'disabled');
    $this->actingAs($employee->refresh(), 'sanctum')->getJson('/api/employee/system/profile')
        ->assertOk()->assertJsonPath('ret', 403);
});
