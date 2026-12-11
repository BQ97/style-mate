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

test('admin operations summarize stores, AI task status and claims without claim secrets', function () {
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
        ->assertJsonPath('data.service_claims', 1);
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
