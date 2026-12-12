<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

test('only active administrators may access every catalog endpoint', function () {
    $plan = SubscriptionPlan::factory()->create();
    $requests = [
        ['get', '/api/admin/subscription-plans'],
        ['post', '/api/admin/subscription-plans'],
        ['get', "/api/admin/subscription-plans/{$plan->id}"],
        ['patch', "/api/admin/subscription-plans/{$plan->id}"],
    ];

    foreach ($requests as [$method, $url]) {
        $this->{$method.'Json'}($url)->assertOk()->assertJsonPath('ret', 401);
    }

    foreach ([Customer::factory()->create(), Employee::factory()->create(), Manager::factory()->create(['status' => 'disabled'])] as $actor) {
        foreach ($requests as [$method, $url]) {
            $this->actingAs($actor, 'sanctum')->{$method.'Json'}($url)->assertOk()->assertJsonPath('ret', 403);
        }
    }

    $this->assertDatabaseCount('admin_audit_logs', 0);
});

test('administrators can maintain the display catalog without changing customer data or making payments', function () {
    Http::fake();
    $customer = Customer::factory()->create();
    $customersBefore = DB::table('customers')->get()->toArray();
    $this->actingAs(Manager::factory()->create(), 'sanctum');

    $response = $this->postJson('/api/admin/subscription-plans', [
        'code' => 'basic', 'name' => '基础套餐', 'description' => '展示说明',
        'duration_label' => '一年', 'benefits' => ['权益一', '权益二'],
        'display_price' => '123.45', 'currency' => 'CNY', 'sort_order' => 5,
        'published_at' => '2000-01-01', 'customer_id' => $customer->id,
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.display_price', '123.45')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.published_at', null)
        ->assertJsonMissingPath('data.customer_id');

    $id = $response->json('data.id');
    $this->getJson("/api/admin/subscription-plans/{$id}")->assertOk()
        ->assertJsonPath('data.benefits.1', '权益二');

    $this->travelTo(now()->startOfSecond());
    $publishedAt = now()->toJSON();
    $this->patchJson("/api/admin/subscription-plans/{$id}", [
        'name' => '更新套餐', 'status' => 'published', 'sort_order' => 1,
        'display_price' => '0.00', 'benefits' => [], 'published_at' => '2000-01-01',
    ])->assertOk()->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.published_at', $publishedAt)
        ->assertJsonPath('data.display_price', '0.00');

    $this->patchJson("/api/admin/subscription-plans/{$id}", ['status' => 'unpublished'])
        ->assertOk()->assertJsonPath('data.status', 'unpublished');
    $this->travel(1)->day();
    $this->patchJson("/api/admin/subscription-plans/{$id}", ['status' => 'published'])
        ->assertOk()->assertJsonPath('data.published_at', $publishedAt);

    expect(DB::table('customers')->get()->toArray())->toEqual($customersBefore);
    Http::assertNothingSent();
});

test('catalog lists all statuses in stable order with pagination and optional status filtering', function () {
    $later = SubscriptionPlan::factory()->create(['sort_order' => 3, 'status' => 'draft']);
    $first = SubscriptionPlan::factory()->create(['sort_order' => 1, 'status' => 'published']);
    $second = SubscriptionPlan::factory()->create(['sort_order' => 1, 'status' => 'unpublished']);
    $this->actingAs(Manager::factory()->create(), 'sanctum');

    $this->getJson('/api/admin/subscription-plans?per_page=2')->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.data.0.id', $first->id)
        ->assertJsonPath('data.data.1.id', $second->id);
    $this->getJson('/api/admin/subscription-plans?per_page=2&page=2')->assertOk()
        ->assertJsonPath('data.data.0.id', $later->id);
    $this->getJson('/api/admin/subscription-plans?status=unpublished')->assertOk()
        ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $second->id);
    $this->getJson('/api/admin/subscription-plans?status=invalid')->assertOk()->assertJsonPath('ret', 422);
});

test('catalog validates fields, immutable codes, identifiers and missing plans', function () {
    $plan = SubscriptionPlan::factory()->create(['code' => 'existing']);
    $this->actingAs(Manager::factory()->create(), 'sanctum');
    $valid = ['code' => 'new', 'name' => '套餐', 'duration_label' => '每月'];

    foreach ([
        [],
        [...$valid, 'code' => 'existing'],
        [...$valid, 'code' => 'bad code'],
        [...$valid, 'display_price' => '-1'],
        [...$valid, 'display_price' => '1.001'],
        [...$valid, 'display_price' => '10000000000.00'],
        [...$valid, 'currency' => 'cny'],
        [...$valid, 'sort_order' => -1],
        [...$valid, 'status' => 'active'],
        [...$valid, 'benefits' => ['key' => 'value']],
        [...$valid, 'benefits' => [['not a string']]],
    ] as $invalid) {
        $this->postJson('/api/admin/subscription-plans', $invalid)->assertOk()->assertJsonPath('ret', 422);
    }

    $this->patchJson("/api/admin/subscription-plans/{$plan->id}", ['code' => 'changed'])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->patchJson("/api/admin/subscription-plans/{$plan->id}", ['name' => null])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->getJson('/api/admin/subscription-plans/0')->assertOk()->assertJsonPath('ret', 422);
    $this->getJson('/api/admin/subscription-plans/99999')->assertOk()->assertJsonPath('ret', 404);
    $this->patchJson('/api/admin/subscription-plans/99999', ['name' => '不存在'])
        ->assertOk()->assertJsonPath('ret', 404);
    expect($plan->refresh()->code)->toBe('existing');
    $this->assertDatabaseCount('admin_audit_logs', 0);
});

test('new plans use display-only defaults and can be published on creation', function () {
    $this->actingAs(Manager::factory()->create(), 'sanctum');
    $response = $this->postJson('/api/admin/subscription-plans', [
        'code' => 'published-plan', 'name' => '套餐', 'duration_label' => '一个月', 'status' => 'published',
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.display_price', '0.00')
        ->assertJsonPath('data.currency', 'CNY')
        ->assertJsonPath('data.sort_order', 0)
        ->assertJsonPath('data.benefits', []);

    expect($response->json('data.published_at'))->not->toBeNull();
});

test('publishing and unpublishing a plan does not alter wardrobe access', function () {
    $customer = Customer::factory()->create();
    $own = Garment::factory()->create(['customer_id' => $customer->id]);
    $other = Garment::factory()->create();
    $manager = Manager::factory()->create();
    $plan = SubscriptionPlan::factory()->create();

    foreach (['published', 'unpublished'] as $status) {
        $this->actingAs($manager, 'sanctum')
            ->patchJson("/api/admin/subscription-plans/{$plan->id}", ['status' => $status])
            ->assertOk()->assertJsonPath('ret', 200);
        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/customer/wardrobe/items/{$own->id}")
            ->assertOk()->assertJsonPath('ret', 200);
        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/customer/wardrobe/items/{$other->id}")
            ->assertOk()->assertJsonPath('ret', 404);
    }
});

test('catalog creation and changes are audited with actor source and actual field values', function () {
    $manager = Manager::factory()->create();
    $this->actingAs($manager, 'sanctum')->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);

    $response = $this->postJson('/api/admin/subscription-plans', [
        'code' => 'audited', 'name' => '原套餐', 'duration_label' => '一年',
        'benefits' => ['权益一'], 'display_price' => '99.00',
    ])->assertOk()->assertJsonPath('ret', 200);
    $id = $response->json('data.id');
    $audit = DB::table('admin_audit_logs')->where('action', 'subscription_plan.create')->sole();
    expect($audit->manager_id)->toBe($manager->id)
        ->and($audit->subject_type)->toBe('subscription_plan')
        ->and($audit->subject_id)->toBe((string) $id)
        ->and($audit->ip_address)->toBe('192.0.2.10')
        ->and(json_decode($audit->old_values, true))->toBe([])
        ->and(json_decode($audit->new_values, true))->toMatchArray([
            'code' => 'audited', 'name' => '原套餐', 'benefits' => ['权益一'],
            'display_price' => '99.00', 'status' => 'draft', 'sort_order' => 0,
        ]);

    $this->patchJson("/api/admin/subscription-plans/{$id}", [
        'name' => '新套餐', 'benefits' => ['新权益'], 'status' => 'published',
        'display_price' => '99.00', 'customer_id' => 123,
    ])->assertOk()->assertJsonPath('ret', 200);
    $audit = DB::table('admin_audit_logs')->where('action', 'subscription_plan.update')->sole();
    $old = json_decode($audit->old_values, true);
    $new = json_decode($audit->new_values, true);
    expect($audit->manager_id)->toBe($manager->id)
        ->and($audit->ip_address)->toBe('192.0.2.10')
        ->and($old)->toMatchArray(['name' => '原套餐', 'benefits' => ['权益一'], 'status' => 'draft', 'published_at' => null])
        ->and($new)->toMatchArray(['name' => '新套餐', 'benefits' => ['新权益'], 'status' => 'published'])
        ->and($new['published_at'])->not->toBeNull()
        ->and($new)->not->toHaveKeys(['display_price', 'customer_id']);

    $this->patchJson("/api/admin/subscription-plans/{$id}", [
        'name' => '新套餐', 'benefits' => ['新权益'], 'status' => 'published', 'display_price' => '99',
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->patchJson("/api/admin/subscription-plans/{$id}", [])->assertOk()->assertJsonPath('ret', 200);
    expect(DB::table('admin_audit_logs')->count())->toBe(2);
});

test('audit write failure rolls back both catalog creation and update', function () {
    $manager = Manager::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => '原套餐', 'status' => 'draft']);
    $this->actingAs($manager, 'sanctum');

    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert into "admin_audit_logs"')) {
            throw new RuntimeException('Audit storage unavailable');
        }
    });

    $this->postJson('/api/admin/subscription-plans', [
        'code' => 'rolled-back', 'name' => '新套餐', 'duration_label' => '一年',
    ])->assertOk()->assertJsonPath('ret', 500);
    $this->assertDatabaseMissing('subscription_plans', ['code' => 'rolled-back']);

    $this->patchJson("/api/admin/subscription-plans/{$plan->id}", [
        'name' => '已修改', 'status' => 'published',
    ])->assertOk()->assertJsonPath('ret', 500);
    $this->assertDatabaseHas('subscription_plans', ['id' => $plan->id, 'name' => '原套餐', 'status' => 'draft', 'published_at' => null]);
    $this->assertDatabaseCount('admin_audit_logs', 0);
});
