<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\Outfit;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use App\Support\OutfitStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

test('admin creates an unassigned store and can later appoint a manager without changing its creator', function () {
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/stores', ['name' => '后台新店'])
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.store.status', 'active')
        ->assertJsonPath('data.store.created_by_employee_id', null)
        ->assertJsonPath('data.store.created_by_manager_id', $admin->id)
        ->assertJsonPath('data.store.manager_employee_id', null);
    $storeId = $response->json('data.store.id');
    expect(DB::table('store_memberships')->where('store_id', $storeId)->count())->toBe(0);
    $this->assertDatabaseHas('admin_audit_logs', [
        'manager_id' => $admin->id, 'action' => 'store.create', 'subject_type' => 'store', 'subject_id' => (string) $storeId,
    ]);

    $this->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => $storeId, 'name' => '员工'])
        ->assertJsonPath('ret', 200);
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/store/members')->assertJsonPath('ret', 403);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$employee->id}", ['role' => 'store_manager'])
        ->assertJsonPath('ret', 200);
    $this->actingAs($employee->fresh(), 'sanctum')->getJson('/api/employee/store/members')->assertJsonPath('ret', 200);
    $this->assertDatabaseHas('stores', [
        'id' => $storeId, 'created_by_employee_id' => null, 'created_by_manager_id' => $admin->id, 'manager_employee_id' => $employee->id,
    ]);
});

test('admin creates a store with a manager employee and returns only manager display fields', function () {
    $admin = Manager::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/stores', [
        'name' => '新店',
        'manager_name' => '李店长',
        'manager_mobile' => '13800001111',
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.store.manager.name', '李店长')
        ->assertJsonPath('data.store.manager.mobile', '13800001111')
        ->assertJsonPath('data.store.created_by_manager_id', $admin->id)
        ->assertJsonMissingPath('data.store.manager.password');

    $store = Store::query()->where('name', '新店')->sole();
    $manager = Employee::query()->where('mobile', '13800001111')->sole();
    expect($store->manager_employee_id)->toBe($manager->id)
        ->and($manager->role)->toBe('store_manager');
    $this->assertDatabaseHas('store_memberships', [
        'store_id' => $store->id,
        'employee_id' => $manager->id,
        'name' => '李店长',
        'status' => 'active',
    ]);
});

test('admin can create and update store manager employee data without losing store creator or membership history', function () {
    $admin = Manager::factory()->create();
    $creator = Employee::factory()->create(['name' => '门店创建员工']);
    $store = Store::factory()->create([
        'name' => '原门店',
        'created_by_employee_id' => $creator->id,
        'created_by_manager_id' => null,
        'manager_employee_id' => null,
    ]);
    $membership = StoreMembership::factory()->create([
        'store_id' => $store->id,
        'employee_id' => $creator->id,
        'name' => '门店创建员工',
        'status' => 'active',
    ]);

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/stores/{$store->id}", [
        'manager_name' => '张店长',
        'manager_mobile' => '13800001234',
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.store.manager.name', '张店长')
        ->assertJsonPath('data.store.manager.mobile', '13800001234')
        ->assertJsonPath('data.store.created_by_employee_id', $creator->id);

    $manager = Employee::query()->where('mobile', '13800001234')->sole();
    expect($manager->name)->toBe('张店长')
        ->and($manager->role)->toBe('store_manager');
    $this->assertDatabaseHas('store_memberships', [
        'store_id' => $store->id,
        'employee_id' => $manager->id,
        'status' => 'active',
    ]);
    $this->assertDatabaseHas('store_memberships', ['id' => $membership->id, 'status' => 'active']);

    $this->patchJson("/api/admin/stores/{$store->id}", [
        'manager_name' => '张店长新名',
        'manager_mobile' => '13800005678',
    ])->assertOk()->assertJsonPath('data.store.manager.name', '张店长新名')
        ->assertJsonPath('data.store.manager.mobile', '13800005678')
        ->assertJsonPath('data.store.created_by_employee_id', $creator->id);

    $manager->refresh();
    expect($manager->name)->toBe('张店长新名')
        ->and($manager->mobile)->toBe('13800005678')
        ->and($store->fresh()->created_by_employee_id)->toBe($creator->id);

    $this->getJson("/api/admin/stores/{$store->id}")
        ->assertOk()->assertJsonPath('data.store.manager.name', '张店长新名')
        ->assertJsonPath('data.store.manager.mobile', '13800005678');
    $this->getJson('/api/admin/stores')
        ->assertOk()->assertJsonPath('data.data.0.manager.name', '张店长新名')
        ->assertJsonPath('data.data.0.manager.mobile', '13800005678');
});

test('admin store list includes the store id and current subscription plan and expiration', function () {
    $admin = Manager::factory()->create();
    $store = Store::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => '基础套餐']);
    StoreSubscription::factory()->create([
        'store_id' => $store->id,
        'subscription_plan_id' => $plan->id,
        'plan_snapshot' => ['name' => '基础套餐'],
        'expires_at' => '2027-01-12 12:00:00',
    ]);

    $this->actingAs($admin, 'sanctum')->getJson('/api/admin/stores')
        ->assertOk()
        ->assertJsonPath('data.data.0.id', $store->id)
        ->assertJsonPath('data.data.0.subscription.plan', '基础套餐')
        ->assertJsonPath('data.data.0.subscription.expires_at', '2027-01-12T12:00:00.000000Z');
});

test('admin store manager data validates mobile pairs and rejects conflicting employee associations', function () {
    $admin = Manager::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/stores', [
        'name' => '门店',
        'manager_name' => '缺手机号',
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->postJson('/api/admin/stores', [
        'name' => '门店',
        'manager_name' => '店长',
        'manager_mobile' => 'abc',
    ])->assertOk()->assertJsonPath('ret', 422);

    $otherStore = Store::factory()->create();
    $existingManager = Employee::factory()->create([
        'name' => '已关联店长',
        'mobile' => '13800009999',
        'role' => 'store_manager',
        'status' => 'active',
    ]);
    $otherStore->update(['manager_employee_id' => $existingManager->id]);
    StoreMembership::factory()->create([
        'store_id' => $otherStore->id,
        'employee_id' => $existingManager->id,
        'status' => 'active',
    ]);

    $this->postJson('/api/admin/stores', [
        'name' => '冲突门店',
        'manager_name' => '已关联店长',
        'manager_mobile' => '13800009999',
    ])->assertOk()->assertJsonPath('ret', 409);
    expect(Store::query()->where('name', '冲突门店')->exists())->toBeFalse();
});

test('store creation rejects unauthorized callers and forged ownership', function () {
    $this->postJson('/api/admin/stores', ['name' => '门店'])->assertJsonPath('ret', 401);
    $this->actingAs(Employee::factory()->create(), 'sanctum')->postJson('/api/admin/stores', ['name' => '门店'])->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(['status' => 'disabled']), 'sanctum')
        ->postJson('/api/admin/stores', ['name' => '门店'])->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(), 'sanctum')->postJson('/api/admin/stores', [])->assertJsonPath('ret', 422);
    $this->postJson('/api/admin/stores', ['name' => str_repeat('a', 201)])->assertJsonPath('ret', 422);
    foreach (['created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'status'] as $field) {
        $this->postJson('/api/admin/stores', ['name' => '门店', $field => 1])->assertJsonPath('ret', 422);
    }
    expect(Store::query()->count())->toBe(0);
    expect(DB::table('admin_audit_logs')->where('action', 'store.create')->count())->toBe(0);
});

test('admin can rename a store without changing its status or historical associations', function () {
    $manager = Manager::factory()->create();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['name' => '原店名', 'created_by_employee_id' => $employee->id]);
    $membership = StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id]);
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null, 'created_by_employee_id' => $employee->id, 'status' => 'saved']);
    $task = AiTask::factory()->create(['store_id' => $store->id, 'created_by_customer_id' => null, 'created_by_employee_id' => $employee->id]);

    $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/stores/{$store->id}", [
        'name' => '新店名',
    ])->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.store.name', '新店名')
        ->assertJsonPath('data.store.status', 'active')->assertJsonPath('data.store.created_by_employee_id', $employee->id);

    $this->assertDatabaseHas('store_memberships', ['id' => $membership->id, 'store_id' => $store->id, 'status' => 'active']);
    $this->assertDatabaseHas('garments', ['id' => $garment->id, 'store_id' => $store->id]);
    $this->assertDatabaseHas('outfits', ['id' => $outfit->id, 'store_id' => $store->id]);
    $this->assertDatabaseHas('ai_tasks', ['id' => $task->id, 'store_id' => $store->id]);
    $audit = DB::table('admin_audit_logs')->where('action', 'store.update')->sole();
    expect($audit->manager_id)->toBe($manager->id)
        ->and(json_decode($audit->old_values, true))->toBe(['name' => '原店名'])
        ->and(json_decode($audit->new_values, true))->toBe(['name' => '新店名']);
    $this->getJson("/api/admin/stores/{$store->id}")->assertJsonPath('data.store.status', 'active');
    $this->getJson('/api/admin/stores?keyword='.urlencode('新店名'))->assertJsonPath('data.data.0.status', 'active');
});

test('store updates validate input and require an active administrator', function () {
    $store = Store::factory()->create(['name' => '原店名']);
    $manager = Manager::factory()->create();

    $this->patchJson("/api/admin/stores/{$store->id}", ['name' => '无权限'])
        ->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs(Employee::factory()->create(), 'sanctum')
        ->patchJson("/api/admin/stores/{$store->id}", ['name' => '无权限'])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(['status' => 'disabled']), 'sanctum')
        ->patchJson("/api/admin/stores/{$store->id}", ['name' => '无权限'])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/stores/{$store->id}", [])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->patchJson("/api/admin/stores/{$store->id}", ['name' => str_repeat('a', 201)])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->patchJson("/api/admin/stores/{$store->id}", ['name' => '新店名', 'status' => 'disabled'])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->patchJson("/api/admin/stores/{$store->id}", ['name' => '新店名', 'created_by_employee_id' => 999])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->patchJson('/api/admin/stores/999999', ['name' => '不存在'])
        ->assertOk()->assertJsonPath('ret', 404);
    $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => '原店名']);
    expect(DB::table('admin_audit_logs')->count())->toBe(0);
});

test('disabling a store revokes store access without deleting history and restoring it restores access', function () {
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create(['role' => 'store_manager']);
    $applicant = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $employee->id]);
    $membership = StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $garment = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id,
        'source' => 'store_product', 'sale_status' => 'available',
    ]);
    $outfit = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id, 'status' => 'saved',
    ]);
    Outfit::factory()->create(['customer_id' => $customer->id, 'status' => 'saved']);
    $task = AiTask::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null]);
    $claimedService = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $claimedLink = ServiceClaimLink::factory()->create(['service_id' => $claimedService->id]);
    ServiceClaim::factory()->create(['service_id' => $claimedService->id, 'claim_link_id' => $claimedLink->id, 'customer_id' => $customer->id]);
    $service = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $claimToken = str_repeat('a', 64);
    ServiceClaimLink::factory()->create(['service_id' => $service->id, 'token_hash' => hash('sha256', $claimToken)]);
    $inviteToken = str_repeat('b', 64);
    StoreInvitation::factory()->create([
        'store_id' => $store->id, 'created_by_employee_id' => $employee->id,
        'token_hash' => hash('sha256', $inviteToken), 'expires_at' => now()->addDay(),
    ]);

    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/wardrobe/items')->assertJsonPath('data.total', 1);
    $this->getJson('/api/employee/store/members')->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')->assertJsonPath('data.total', 1);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/stores/{$store->id}/status", ['status' => 'disabled'])
        ->assertJsonPath('ret', 200)->assertJsonPath('data.status', 'disabled');

    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/wardrobe/items')->assertJsonPath('ret', 403);
    $this->getJson("/api/employee/outfits/{$outfit->id}")->assertJsonPath('ret', 403);
    $this->getJson("/api/employee/ai-tasks/{$task->id}")->assertJsonPath('ret', 403);
    $this->getJson('/api/employee/store/members')->assertJsonPath('ret', 403);
    $this->getJson('/api/employee/system/profile')->assertJsonPath('data.store', null);
    expect(app(OutfitStore::class)->visible($employee, null)->exists())->toBeFalse();
    $this->deleteJson('/api/employee/membership')->assertJsonPath('ret', 403);
    $this->actingAs($applicant, 'sanctum')->postJson('/api/employee/membership/applications', [
        'store_id' => $store->id, 'name' => '申请人',
    ])->assertJsonPath('ret', 422);
    $this->postJson('/api/employee/invitations/accept', ['token' => $inviteToken])->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')->assertJsonPath('data.total', 0);
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/claim-links/{$claimToken}")->assertJsonPath('ret', 404);
    $this->postJson("/api/customer/claim-links/{$claimToken}/claim", ['confirmed' => true])->assertJsonPath('ret', 404);

    $this->assertDatabaseHas('store_memberships', ['id' => $membership->id, 'status' => 'active']);
    $this->assertDatabaseHas('garments', ['id' => $garment->id, 'store_id' => $store->id]);
    $this->assertDatabaseHas('outfits', ['id' => $outfit->id, 'store_id' => $store->id]);
    $this->assertDatabaseHas('ai_tasks', ['id' => $task->id, 'store_id' => $store->id]);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/stores/{$store->id}/status", ['status' => 'active'])
        ->assertJsonPath('ret', 200)->assertJsonPath('data.status', 'active');
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/wardrobe/items')->assertJsonPath('data.total', 1);
    $this->getJson('/api/employee/store/members')->assertJsonPath('ret', 200);
    $this->actingAs($applicant, 'sanctum')->postJson('/api/employee/invitations/accept', ['token' => $inviteToken])
        ->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')->assertJsonPath('data.total', 1);
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/claim-links/{$claimToken}")->assertJsonPath('ret', 200);
    expect(DB::table('admin_audit_logs')->where('action', 'store.update_status')->count())->toBe(2);
});

test('store status changes require active admin and a valid target and state', function () {
    $store = Store::factory()->create();
    $url = "/api/admin/stores/{$store->id}/status";

    $this->patchJson($url, ['status' => 'disabled'])->assertJsonPath('ret', 401);
    $this->actingAs(Employee::factory()->create(), 'sanctum')->patchJson($url, ['status' => 'disabled'])->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(['status' => 'disabled']), 'sanctum')->patchJson($url, ['status' => 'disabled'])->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(), 'sanctum')->patchJson($url, ['status' => 'deleted'])->assertJsonPath('ret', 422);
    $this->patchJson('/api/admin/stores/999999/status', ['status' => 'disabled'])->assertJsonPath('ret', 404);
    $this->assertDatabaseHas('stores', ['id' => $store->id, 'status' => 'active']);
    expect(DB::table('admin_audit_logs')->where('action', 'store.update_status')->count())->toBe(0);
});
