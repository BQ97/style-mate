<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('admin operations summarize stores and AI task status without claim secrets', function () {
    $manager = Manager::factory()->create();
    $employee = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $store = Store::factory()->create(['name' => 'Main Store']);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    AiTask::factory()->create(['status' => 'failed', 'created_by_customer_id' => $customer->id]);
    $service = ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $employee->id]);
    $link = ServiceClaimLink::factory()->create(['service_id' => $service->id]);
    $claim = ServiceClaim::factory()->create([
        'service_id' => $service->id, 'claim_link_id' => $link->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/dashboard/overview')
        ->assertOk()->assertJsonPath('data.stores', 1)
        ->assertJsonPath('data.ai_tasks.failed', 1)
        ->assertJsonMissingPath('data.service_claims');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/stores?keyword=Main')
        ->assertOk()->assertJsonPath('data.data.0.active_members_count', 1);
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/stores/{$store->id}")
        ->assertOk()->assertJsonPath('data.membership_summary.active', 1);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/service-claims?store_id='.$store->id)
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonMissing(['token_hash' => $link->token_hash]);
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/service-claims/{$claim->id}")
        ->assertOk()->assertJsonPath('data.customer.id', $customer->id)
        ->assertJsonMissingPath('data.claim.claim_link_id');
});

test('dashboard reports bounded task metrics without exposing private data', function () {
    $this->travelTo(now()->startOfSecond());
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'recognition', 'status' => 'failed']);
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'recognition', 'status' => 'succeeded']);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'status' => 'pending',
        'input' => ['operation' => 'plan', 'prompt' => 'private prompt'],
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'status' => 'failed',
        'input' => ['operation' => 'mannequin_render', 'image_ref' => 'private image'],
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'try_on', 'status' => 'succeeded',
        'created_at' => now()->subDays(31),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/dashboard/overview?days=30')
        ->assertOk()->assertJsonPath('data.operations.recognition.failure_rate', 0.5)
        ->assertJsonPath('data.operations.plan.pending', 1)
        ->assertJsonPath('data.operations.mannequin_render.failed', 1)
        ->assertJsonPath('data.operations.try_on.succeeded', 0)
        ->assertJsonPath('data.operations.try_on.failure_rate', null)
        ->assertJsonPath('data.operations.recognition.average_duration_ms', null)
        ->assertJsonPath('data.operations.recognition.cost', null)
        ->assertJsonMissing(['prompt' => 'private prompt'])
        ->assertJsonMissing(['image_ref' => 'private image']);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/dashboard/overview?days=366')
        ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '统计天数不能超过365天。');
    $this->actingAs($customer, 'sanctum')->getJson('/api/admin/dashboard/overview')
        ->assertOk()->assertJsonPath('ret', 403);
});
