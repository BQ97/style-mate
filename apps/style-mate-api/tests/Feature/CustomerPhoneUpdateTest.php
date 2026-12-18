<?php

use App\Models\Customer;
use App\Support\WechatMiniProgramAuthenticator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

test('a customer can change their phone using an authorized WeChat phone code', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->with('customer', 'wechat-code')
        ->andReturn('13800000002');

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.customer.id', $customer->id)
        ->assertJsonPath('data.customer.mobile', '138****0002')
        ->assertJsonPath('data.changes_remaining', 2)
        ->assertJsonMissing(['13800000002']);

    expect($response->json('data.customer.mobile'))->not->toBe('13800000002');
    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000002']);
    $this->assertDatabaseCount('customer_phone_changes', 1);
});

test('a customer cannot change to a number already owned by another account', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    Customer::factory()->create(['mobile' => '13800000002']);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->andReturn('13800000002');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 409)
        ->assertJsonPath('msg', '该手机号已绑定其他账号。');

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000001']);
    $this->assertDatabaseCount('customer_phone_changes', 0);
});

test('a duplicate phone is rejected before checking the annual change limit', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    Customer::factory()->create(['mobile' => '13800000002']);
    DB::table('customer_phone_changes')->insert(collect(range(1, 3))->map(fn (): array => [
        'customer_id' => $customer->id,
        'changed_at' => now()->subMonths(3),
        'created_at' => now()->subMonths(3),
        'updated_at' => now()->subMonths(3),
    ])->all());
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->andReturn('13800000002');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 409)
        ->assertJsonPath('msg', '该手机号已绑定其他账号。');

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000001']);
    $this->assertDatabaseCount('customer_phone_changes', 3);
});

test('a customer may change their phone three times in a rolling year', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->times(4)
        ->andReturn('13800000002', '13800000003', '13800000004', '13800000005');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', [])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    foreach (range(2, 4) as $number) {
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
            ->assertOk()
            ->assertJsonPath('ret', 200);
    }

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 429)
        ->assertJsonPath('msg', '一年内手机号变更次数已达上限。');

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000004']);
    $this->assertDatabaseCount('customer_phone_changes', 3);
});

test('a customer can reuse their current phone without consuming a change', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->andReturn('13800000001');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.changes_remaining', 3);

    $this->assertDatabaseCount('customer_phone_changes', 0);
});

test('a phone change older than one year does not count toward the annual limit', function () {
    $this->travelTo('2026-12-18 12:00:00');
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    DB::table('customer_phone_changes')->insert([
        'customer_id' => $customer->id,
        'changed_at' => now()->subYear()->subSecond(),
        'created_at' => now()->subYear()->subSecond(),
        'updated_at' => now()->subYear()->subSecond(),
    ]);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->andReturn('13800000002');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.changes_remaining', 2);

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000002']);
    $this->assertDatabaseCount('customer_phone_changes', 2);
});

test('invalid phone authorization leaves the customer and change count untouched', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);
    $this->mock(WechatMiniProgramAuthenticator::class)
        ->shouldReceive('authorizedMobile')
        ->once()
        ->andReturnUsing(fn (): never => abort(401, '微信手机号授权无效或已过期。'));

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/system/profile/phone', ['phone_code' => 'expired-code'])
        ->assertOk()
        ->assertJsonPath('ret', 401);

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000001']);
    $this->assertDatabaseCount('customer_phone_changes', 0);
});

test('an unauthenticated request cannot change a customer phone', function () {
    $customer = Customer::factory()->create(['mobile' => '13800000001']);

    $this->postJson('/api/customer/system/profile/phone', ['phone_code' => 'wechat-code'])
        ->assertOk()
        ->assertJsonPath('ret', 401);

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'mobile' => '13800000001']);
    $this->assertDatabaseCount('customer_phone_changes', 0);
});
