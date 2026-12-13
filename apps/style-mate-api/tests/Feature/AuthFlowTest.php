<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use EasyWeChat\MiniApp\Application as MiniAppApplication;
use EasyWeChat\MiniApp\Utils;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config()->set('easywechat.mini_app.employee', [
        'app_id' => 'wx-test',
        'secret' => 'test-secret',
    ]);
    config()->set('easywechat.mini_app.customer', [
        'app_id' => 'wx-test',
        'secret' => 'test-secret',
    ]);
});

function fakeWechatMiniProgram(
    string $miniApp,
    int $attempts = 1,
    string $openid = 'wechat-open-id',
    string $mobile = '13800000000',
    ?string $unionid = 'wechat-union-id',
): void {
    $utils = Mockery::mock(Utils::class);
    $utils->shouldReceive('codeToSession')
        ->times($attempts)
        ->with('login-code')
        ->andReturn([
            'openid' => $openid,
            'unionid' => $unionid,
        ]);
    $utils->shouldReceive('getPhoneNumber')
        ->times($attempts)
        ->with('phone-code')
        ->andReturn([
            'phone_info' => [
                'phoneNumber' => $mobile,
            ],
        ]);

    $miniProgram = Mockery::mock(MiniAppApplication::class);
    $miniProgram->shouldReceive('getUtils')->times($attempts * 2)->andReturn($utils);
    app()->instance("easywechat.mini_app.{$miniApp}", $miniProgram);
}

test('employee WeChat login registers once and issues a bearer token', function () {
    fakeWechatMiniProgram('employee', attempts: 2);

    $firstResponse = $this->postJson('/api/employee/auth/wechat/phone-login', [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.mobile_update_required', false)
        ->assertJsonPath('data.employee.role', 'employee');

    $secondResponse = $this->postJson('/api/employee/auth/wechat/phone-login', [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.employee.id', $firstResponse->json('data.employee.id'));

    expect($firstResponse->json('data.access_token'))->toBeString()
        ->and(Employee::query()->count())->toBe(1);

    $this->assertDatabaseHas('employees', [
        'id' => $firstResponse->json('data.employee.id'),
        'mobile' => '13800000000',
        'mini_appid' => 'wx-test',
        'mini_openid' => 'wechat-open-id',
        'unionid' => 'wechat-union-id',
        'role' => 'employee',
        'status' => 'active',
    ]);
});

test('customer WeChat login registers and issues a bearer token', function () {
    fakeWechatMiniProgram('customer');

    $response = $this->postJson('/api/customer/auth/wechat/phone-login', [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.mobile_update_required', false)
        ->assertJsonPath('data.customer.name', null);

    expect($response->json('data.access_token'))->toBeString();

    $this->assertDatabaseHas('customers', [
        'id' => $response->json('data.customer.id'),
        'mobile' => '13800000000',
        'mini_appid' => 'wx-test',
        'mini_openid' => 'wechat-open-id',
        'unionid' => 'wechat-union-id',
        'status' => 'active',
    ]);
});

test('admin can log in by email and use and revoke the bearer token', function () {
    $manager = Manager::query()->create([
        'name' => 'Administrator',
        'mobile' => '13800000001',
        'email' => 'admin@example.com',
        'password' => 'correct-password',
        'role' => 'super_admin',
    ]);

    $loginResponse = $this->postJson('/api/admin/auth/login', [
        'username' => 'admin@example.com',
        'password' => 'correct-password',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.manager.id', $manager->id);

    $accessToken = $loginResponse->json('data.access_token');

    expect($accessToken)->toBeString()
        ->and($manager->fresh()->last_login_at)->not->toBeNull();

    $this->withToken($accessToken)->getJson('/api/admin/auth/profile')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.manager.email', 'admin@example.com')
        ->assertJsonMissingPath('data.manager.password');

    $this->withToken($accessToken)->postJson('/api/admin/auth/logout')
        ->assertOk()
        ->assertJsonPath('data.revoked', true);

    expect($manager->tokens()->count())->toBe(0);

    auth()->forgetGuards();

    $this->withToken($accessToken)->getJson('/api/admin/auth/profile')
        ->assertOk()
        ->assertJsonPath('ret', 401);
});

test('admin can log in by mobile number', function () {
    Manager::query()->create([
        'name' => 'Administrator',
        'mobile' => '13800000001',
        'email' => 'admin@example.com',
        'password' => 'correct-password',
        'role' => 'super_admin',
    ]);

    $this->postJson('/api/admin/auth/login', [
        'username' => '13800000001',
        'password' => 'correct-password',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.manager.email', 'admin@example.com');
});

test('admin login rejects an incorrect password for an existing account', function () {
    Manager::query()->create([
        'name' => 'Administrator',
        'mobile' => '13800000001',
        'email' => 'admin@example.com',
        'password' => 'correct-password',
        'role' => 'super_admin',
    ]);

    $this->postJson('/api/admin/auth/login', [
        'username' => 'admin@example.com',
        'password' => 'incorrect-password',
    ])->assertOk()
        ->assertExactJson([
            'ret' => 401,
            'data' => null,
            'msg' => '账号或密码错误。',
        ]);

    expect(Manager::query()->first()->tokens()->count())->toBe(0);
});

test('employee and customer accounts cannot use each other login sessions', function (
    string $modelClass,
    string $logoutPath,
): void {
    $account = $modelClass::factory()->create();
    $accessToken = $account->createToken('test')->plainTextToken;

    $this->withToken($accessToken)->postJson($logoutPath)
        ->assertOk()
        ->assertJsonPath('ret', 403);
})->with([
    'employee token on customer endpoint' => [Employee::class, '/api/customer/auth/logout'],
    'customer token on employee endpoint' => [Customer::class, '/api/employee/auth/logout'],
]);

test('disabled employee and customer accounts cannot log in', function (
    string $modelClass,
    string $miniApp,
    string $loginPath,
): void {
    $modelClass::factory()->create([
        'mobile' => '13800000000',
        'mini_appid' => 'wx-test',
        'mini_openid' => 'wechat-open-id',
        'status' => 'disabled',
    ]);
    fakeWechatMiniProgram($miniApp);

    $this->postJson($loginPath, [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 403)
        ->assertJsonPath('data', null);

    expect($modelClass::query()->first()->last_login_at)->toBeNull()
        ->and($modelClass::query()->first()->tokens()->count())->toBe(0);
})->with([
    'disabled employee' => [Employee::class, 'employee', '/api/employee/auth/wechat/phone-login'],
    'disabled customer' => [Customer::class, 'customer', '/api/customer/auth/wechat/phone-login'],
]);

test('matching a WeChat identity and mobile on different records is rejected', function (
    string $modelClass,
    string $miniApp,
    string $loginPath,
): void {
    $modelClass::factory()->create([
        'mobile' => '13800000001',
        'mini_appid' => 'wx-test',
        'mini_openid' => 'wechat-open-id',
    ]);
    $modelClass::factory()->create(['mobile' => '13800000000']);
    fakeWechatMiniProgram($miniApp);

    $this->postJson($loginPath, [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 409)
        ->assertJsonPath('data', null);
})->with([
    'employee identity conflict' => [Employee::class, 'employee', '/api/employee/auth/wechat/phone-login'],
    'customer identity conflict' => [Customer::class, 'customer', '/api/customer/auth/wechat/phone-login'],
]);

test('an existing WeChat account keeps its mobile when the authorized mobile changes', function (
    string $modelClass,
    string $miniApp,
    string $loginPath,
    string $table,
): void {
    $account = $modelClass::factory()->create([
        'mobile' => '13800000001',
        'mini_appid' => 'wx-test',
        'mini_openid' => 'wechat-open-id',
        'unionid' => 'wechat-union-id',
    ]);
    fakeWechatMiniProgram($miniApp);

    $this->postJson($loginPath, [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mobile_update_required', true);

    $this->assertDatabaseHas($table, [
        'id' => $account->id,
        'mobile' => '13800000001',
    ]);
})->with([
    'employee mobile change' => [Employee::class, 'employee', '/api/employee/auth/wechat/phone-login', 'employees'],
    'customer mobile change' => [Customer::class, 'customer', '/api/customer/auth/wechat/phone-login', 'customers'],
]);

test('logging in with a registered mobile preserves a different existing WeChat binding', function (
    string $modelClass,
    string $miniApp,
    string $loginPath,
    string $table,
): void {
    $account = $modelClass::factory()->create([
        'mobile' => '13800000000',
        'mini_appid' => 'wx-existing',
        'mini_openid' => 'existing-open-id',
        'unionid' => 'existing-union-id',
    ]);
    fakeWechatMiniProgram($miniApp, openid: 'new-open-id', unionid: 'new-union-id');

    $this->postJson($loginPath, [
        'login_code' => 'login-code',
        'phone_code' => 'phone-code',
    ])->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mobile_update_required', false);

    $this->assertDatabaseHas($table, [
        'id' => $account->id,
        'mobile' => '13800000000',
        'mini_appid' => 'wx-existing',
        'mini_openid' => 'existing-open-id',
        'unionid' => 'existing-union-id',
    ]);
})->with([
    'employee existing binding' => [Employee::class, 'employee', '/api/employee/auth/wechat/phone-login', 'employees'],
    'customer existing binding' => [Customer::class, 'customer', '/api/customer/auth/wechat/phone-login', 'customers'],
]);
