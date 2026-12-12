<?php

use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('an employee can create a store and becomes its active manager', function () {
    $employee = Employee::factory()->create(['name' => '店长']);

    $created = $this->actingAs($employee, 'sanctum')->postJson('/api/employee/stores', ['name' => '新店'])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.role', 'store_manager');

    $storeId = $created->json('data.store.id');
    expect(Store::query()->find($storeId)->created_by_employee_id)->toBe($employee->id);
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/membership')
        ->assertOk()->assertJsonPath('data.membership.store_id', $storeId)
        ->assertJsonPath('data.membership.role', 'store_manager');
    $this->actingAs($employee, 'sanctum')->deleteJson('/api/employee/membership')
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/stores', ['name' => '第二家'])
        ->assertOk()->assertJsonPath('ret', 409);
});

test('a manager approves a pending member and leaving revokes store access', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);

    $applied = $this->actingAs($employee, 'sanctum')->postJson('/api/employee/membership/applications', [
        'store_id' => $store->id, 'name' => '申请人',
    ])->assertOk()->assertJsonPath('data.status', 'pending');
    $membershipId = $applied->json('data.membership_id');
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/membership/applications', [
        'store_id' => $store->id, 'name' => '重复',
    ])->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/join-requests')
        ->assertOk()->assertJsonPath('data.data.0.id', $membershipId);
    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/join-requests/{$membershipId}/approve")
        ->assertOk()->assertJsonPath('data.status', 'active');
    $this->actingAs($employee, 'sanctum')->deleteJson('/api/employee/membership')
        ->assertOk()->assertJsonPath('data.status', 'removed');
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/membership')
        ->assertOk()->assertJsonPath('data.membership', null);
});

test('a manager invitation is one time and stored only as a hash', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $other = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);

    $created = $this->actingAs($manager, 'sanctum')->postJson('/api/employee/store/invitations', [
        'expires_at' => now()->addDay()->toISOString(),
    ])->assertOk()->assertJsonPath('ret', 200);
    $token = $created->json('data.token');
    $invitation = StoreInvitation::query()->findOrFail($created->json('data.invitation_id'));
    expect($invitation->token_hash)->toBe(hash('sha256', $token));

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/invitations/accept', ['token' => $token])
        ->assertOk()->assertJsonPath('data.status', 'active');
    $this->actingAs($other, 'sanctum')->postJson('/api/employee/invitations/accept', ['token' => $token])
        ->assertOk()->assertJsonPath('ret', 422);
});

test('a normal employee cannot administer members and a manager cannot act on another store', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $otherApplicant = StoreMembership::factory()->create(['store_id' => $otherStore->id, 'status' => 'pending']);

    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/store/members')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/join-requests/{$otherApplicant->id}/approve")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($manager, 'sanctum')->deleteJson("/api/employee/store/members/{$manager->id}")
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($manager, 'sanctum')->deleteJson("/api/employee/store/members/{$employee->id}")
        ->assertOk()->assertJsonPath('data.status', 'removed');
});

test('member and application lists use separate default and allowed statuses', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'status' => 'pending']);

    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/members')
        ->assertOk()->assertJsonPath('data.total', 1);
    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/join-requests')
        ->assertOk()->assertJsonPath('data.total', 1);
    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/members?status=pending')
        ->assertOk()->assertJsonPath('ret', 422);
});

test('rejected and expired access cannot become an active membership', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $applicant = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    $pending = StoreMembership::factory()->create([
        'store_id' => $store->id, 'employee_id' => $applicant->id, 'status' => 'pending',
    ]);
    $expiredToken = str_repeat('a', 64);
    StoreInvitation::factory()->create([
        'store_id' => $store->id, 'created_by_employee_id' => $manager->id,
        'token_hash' => hash('sha256', $expiredToken), 'expires_at' => now()->subMinute(),
    ]);

    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/join-requests/{$pending->id}/reject")
        ->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/join-requests/{$pending->id}/approve")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($applicant, 'sanctum')->postJson('/api/employee/invitations/accept', ['token' => $expiredToken])
        ->assertOk()->assertJsonPath('ret', 422);
    expect($pending->fresh()->status)->toBe('rejected');
});

test('a manager can hand over the store to an active member and then leave', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $successor = Employee::factory()->create();
    $outsider = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $manager->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $successor->id]);

    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/manager-transfer/{$outsider->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($manager, 'sanctum')->postJson("/api/employee/store/manager-transfer/{$successor->id}")
        ->assertOk()->assertJsonPath('data.manager_employee_id', $successor->id);
    expect($store->fresh()->manager_employee_id)->toBe($successor->id)
        ->and($store->created_by_employee_id)->toBe($manager->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/employee/store/members')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($successor->refresh(), 'sanctum')->getJson('/api/employee/store/members')
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($manager, 'sanctum')->deleteJson('/api/employee/membership')
        ->assertOk()->assertJsonPath('data.status', 'removed');
});
