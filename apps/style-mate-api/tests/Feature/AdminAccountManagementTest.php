<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Support\WechatMiniProgramAuthenticator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(LazilyRefreshDatabase::class);

test('super admin can manage manager accounts with minimal output and audit records', function () {
    $admin = Manager::factory()->create(['role' => 'super_admin']);

    $this->actingAs($admin, 'sanctum')->getJson('/api/admin/managers')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonMissingPath('data.data.0.password');

    $create = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/managers', [
        'name' => 'Second Admin',
        'nickname' => 'Second',
        'email' => 'second@example.com',
        'mobile' => '13800009999',
        'password' => 'password-123',
        'role' => 'admin',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.manager.email', 'second@example.com')
        ->assertJsonMissingPath('data.manager.password');

    $managerId = $create->json('data.manager.id');
    $manager = Manager::query()->findOrFail($managerId);
    expect(Hash::check('password-123', $manager->password))->toBeTrue()
        ->and($manager->password)->not->toBe('password-123');

    $this->actingAs($admin, 'sanctum')->getJson("/api/admin/managers/{$managerId}")
        ->assertOk()
        ->assertJsonPath('data.manager.role', 'admin')
        ->assertJsonMissingPath('data.manager.password');

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/managers/{$managerId}", [
        'name' => 'Updated Admin',
    ])->assertOk()
        ->assertJsonPath('data.manager.name', 'Updated Admin')
        ->assertJsonMissingPath('data.manager.password');

    expect($manager->fresh()->name)->toBe('Updated Admin')
        ->and(Hash::check('password-123', $manager->fresh()->password))->toBeTrue();

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/managers/{$managerId}", [
        'password' => 'new-password-123',
    ])->assertOk()
        ->assertJsonPath('ret', 422);
    expect(Hash::check('password-123', $manager->fresh()->password))->toBeTrue()
        ->and(Hash::check('new-password-123', $manager->fresh()->password))->toBeFalse();

    $managerToken = $manager->fresh()->createToken('manager')->plainTextToken;
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/managers/{$managerId}/status", ['status' => 'disabled'])
        ->assertOk()
        ->assertJsonPath('data.status', 'disabled');
    expect($manager->fresh()->status)->toBe('disabled')
        ->and($manager->fresh()->tokens()->count())->toBe(0);
    auth()->forgetGuards();
    $this->withToken($managerToken)->getJson('/api/admin/auth/profile')
        ->assertOk()->assertJsonPath('ret', 401);

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/managers/{$managerId}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);
    expect(Manager::query()->find($managerId))->toBeNull();

    expect(DB::table('admin_audit_logs')->where('subject_type', 'manager')->count())->toBe(4);
});

test('manager account endpoints reject unauthorized actors and protect the last super admin and current session', function () {
    $admin = Manager::factory()->create(['role' => 'super_admin']);
    $employee = Employee::factory()->create();
    $disabled = Manager::factory()->create(['role' => 'admin', 'status' => 'disabled']);

    $this->getJson('/api/admin/managers')->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs($employee, 'sanctum')->getJson('/api/admin/managers')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($disabled, 'sanctum')->getJson('/api/admin/managers')
        ->assertOk()->assertJsonPath('ret', 403);

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/managers/{$admin->id}/status", ['status' => 'disabled'])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/managers/{$admin->id}")
        ->assertOk()->assertJsonPath('ret', 409);

    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/managers', [
        'email' => $admin->email,
        'mobile' => '13800008888',
        'password' => 'password-123',
    ])->assertOk()->assertJsonPath('ret', 422);

    $lastAdmin = Manager::factory()->create(['role' => 'super_admin']);
    $admin->update(['status' => 'disabled']);
    $this->actingAs($lastAdmin, 'sanctum')->patchJson("/api/admin/managers/{$lastAdmin->id}/status", ['status' => 'disabled'])
        ->assertOk()->assertJsonPath('ret', 409);
});

test('admin precreates employee without credentials and verified WeChat login binds that account', function () {
    $manager = Manager::factory()->create();
    $response = $this->actingAs($manager, 'sanctum')->postJson('/api/admin/employees', [
        'name' => 'Staff', 'mobile' => '13800000000',
    ])->assertOk()->assertJsonPath('ret', 200)->assertJsonMissingPath('data.employee.mobile');
    $employee = Employee::query()->findOrFail($response->json('data.employee.id'));
    expect($employee->mini_openid)->toBeNull()->and($employee->mini_appid)->toBeNull();
    $this->actingAs($manager, 'sanctum')->postJson('/api/admin/employees', ['mobile' => '13800000000'])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($manager, 'sanctum')->postJson('/api/admin/employees', ['mobile' => '13800000001', 'mini_openid' => 'fake'])
        ->assertOk()->assertJsonPath('ret', 422);

    $this->mock(WechatMiniProgramAuthenticator::class)->shouldReceive('authenticate')->once()->andReturn([
        'app_id' => 'real-app', 'openid' => 'real-openid', 'unionid' => null, 'mobile' => '13800000000',
    ]);
    $this->postJson('/api/employee/auth/wechat/phone-login', ['login_code' => 'code', 'phone_code' => 'code'])
        ->assertOk()->assertJsonPath('data.employee.id', $employee->id);
    expect($employee->fresh()->mini_openid)->toBe('real-openid');
    $audit = DB::table('admin_audit_logs')->where('action', 'employee.created')->first();
    expect($audit->manager_id)->toBe($manager->id)->and($audit->new_values)->not->toContain('13800000000');
});

test('admin can manage profiles with minimal output and rejects protected fields and unauthorized actors', function () {
    $admin = Manager::factory()->create();
    $disabled = Manager::factory()->create(['status' => 'disabled']);
    $employee = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $this->actingAs($employee, 'sanctum')->patchJson("/api/admin/customers/{$customer->id}", ['name' => 'blocked'])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($disabled, 'sanctum')->postJson('/api/admin/employees', ['mobile' => '13800000002'])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/customers/{$customer->id}", ['mobile' => '13800000003'])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$employee->id}", ['mini_openid' => 'fake'])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/customers/{$customer->id}", ['name' => 'New customer'])
        ->assertOk()->assertJsonPath('data.customer.name', 'New customer')->assertJsonMissingPath('data.customer.mobile')
        ->assertJsonMissingPath('data.customer.mini_openid');
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$employee->id}", ['nickname' => 'New staff'])
        ->assertOk()->assertJsonPath('data.employee.nickname', 'New staff')->assertJsonMissingPath('data.employee.mobile');
    $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/customers/999999', ['name' => 'Missing'])
        ->assertOk()->assertJsonPath('ret', 404);
    $audit = DB::table('admin_audit_logs')->where('action', 'customer.updated')->first();
    expect($audit->new_values)->toContain('name')->not->toContain('New customer');
});

test('membership assignment transfer and removal preserve history and immediately change store access', function () {
    $admin = Manager::factory()->create();
    $owner = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $owner->id]);
    StoreMembership::factory()->create(['employee_id' => $owner->id, 'store_id' => $store->id]);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => $store->id, 'name' => 'Staff'])
        ->assertOk()->assertJsonPath('data.membership.status', 'active');
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/wardrobe/items')->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($admin, 'sanctum')->getJson("/api/admin/employees?store_id={$store->id}&role=employee")
        ->assertOk()->assertJsonPath('data.total', 1);
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/store/members')->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$employee->id}", ['role' => 'store_manager'])
        ->assertOk()->assertJsonPath('data.employee.role', 'store_manager');
    expect($store->fresh()->manager_employee_id)->toBe($employee->id)
        ->and($store->created_by_employee_id)->toBe($owner->id)
        ->and($owner->fresh()->role)->toBe('employee');
    $this->actingAs($owner->fresh(), 'sanctum')->getJson('/api/employee/store/members')->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($employee->fresh(), 'sanctum')->getJson('/api/employee/store/members')->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => null])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$owner->id}/membership", ['store_id' => null])
        ->assertOk()->assertJsonPath('data.membership', null);
    expect($owner->memberships()->where('status', 'removed')->count())->toBe(1);
    $this->actingAs($owner->fresh(), 'sanctum')->getJson('/api/employee/wardrobe/items')->assertOk()->assertJsonPath('ret', 403);
    expect(DB::table('admin_audit_logs')->where('action', 'employee.membership.updated')->count())->toBe(2);
});

test('moving an employee terminates pending or active membership and retains history', function (string $oldStatus, string $finalStatus) {
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create();
    $old = Store::factory()->create();
    $new = Store::factory()->create();
    $membership = StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $old->id, 'status' => $oldStatus]);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => $new->id, 'name' => 'Staff'])
        ->assertOk()->assertJsonPath('data.membership.store_id', $new->id)->assertJsonPath('data.membership.status', 'active');
    expect($membership->fresh()->status)->toBe($finalStatus)
        ->and($employee->memberships()->whereIn('status', ['active', 'pending'])->count())->toBe(1);
    $this->actingAs($admin, 'sanctum')->getJson("/api/admin/employees/{$employee->id}")
        ->assertOk()->assertJsonMissingPath('data.employee.mobile')->assertJsonMissingPath('data.employee.mini_openid');
})->with([['pending', 'rejected'], ['active', 'removed']]);

test('invalid membership changes do not replace the current relationship', function () {
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    $current = StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $inactive = Store::factory()->create();
    DB::table('stores')->where('id', $inactive->id)->update(['status' => 'disabled']);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => $inactive->id, 'name' => 'Staff'])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => 999999, 'name' => 'Staff'])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($admin, 'sanctum')->putJson("/api/admin/employees/{$employee->id}/membership", ['store_id' => $store->id])
        ->assertOk()->assertJsonPath('ret', 422);
    expect($current->fresh()->status)->toBe('active');
});

test('only an active store member can be promoted and the owner cannot be demoted without handover', function () {
    $admin = Manager::factory()->create();
    $owner = Employee::factory()->create(['role' => 'store_manager']);
    $outsider = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $owner->id]);
    StoreMembership::factory()->create(['employee_id' => $owner->id, 'store_id' => $store->id]);

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$outsider->id}", ['role' => 'store_manager'])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/employees/{$owner->id}", ['role' => 'employee'])
        ->assertOk()->assertJsonPath('ret', 409);
    expect($owner->fresh()->role)->toBe('store_manager')->and($store->fresh()->created_by_employee_id)->toBe($owner->id);
});

test('disabling employee and customer revokes tokens permanently and audits without deleting data', function () {
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private-image']);
    $membership = StoreMembership::factory()->create(['employee_id' => $employee->id]);
    $employeeToken = $employee->createToken('employee')->plainTextToken;
    $customerToken = $customer->createToken('customer')->plainTextToken;
    foreach (['employees' => $employee, 'customers' => $customer] as $path => $account) {
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/{$path}/{$account->id}/status", ['status' => 'disabled'])
            ->assertOk()->assertJsonPath('data.status', 'disabled');
        expect($account->tokens()->count())->toBe(0);
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/{$path}/{$account->id}/status", ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.status', 'active');
    }
    auth()->forgetGuards();
    $this->withToken($employeeToken)->getJson('/api/employee/system/profile')->assertOk()->assertJsonPath('ret', 401);
    auth()->forgetGuards();
    $this->withToken($customerToken)->getJson('/api/customer/system/profile')->assertOk()->assertJsonPath('ret', 401);
    expect($membership->fresh()->status)->toBe('active');
    expect($garment->fresh()->image_ref)->toBe('private-image');
    expect(DB::table('admin_audit_logs')->where('action', 'employee.status.updated')->count())->toBe(2)
        ->and(DB::table('admin_audit_logs')->where('action', 'customer.status.updated')->count())->toBe(2);
});
