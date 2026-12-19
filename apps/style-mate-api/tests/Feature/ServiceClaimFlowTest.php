<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('saved store plan can be shared and claimed once with an independent customer snapshot', function () {
    $employee = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $service = ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $employee->id]);
    $outfit = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'service_id' => $service->id,
        'created_by_employee_id' => $employee->id, 'status' => 'saved', 'title' => '春日搭配',
    ]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['category' => 'top', 'color' => 'blue']]);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/services/{$service->id}/claim-links", ['expires_at' => now()->addDay()->toISOString()])
        ->assertOk()->assertJsonPath('ret', 200);
    $token = $created->json('data.token');
    $link = ServiceClaimLink::query()->findOrFail($created->json('data.link_id'));
    expect($link->token_hash)->toBe(hash('sha256', $token));
    expect($created->json('data.url'))->toContain('/api/customer/claim-links/'.$token);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/customer/claim-links/{$token}")
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/customer/claim-links/{$token}/claim", ['confirmed' => true])
        ->assertOk()->assertJsonPath('ret', 403);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/claim-links/{$token}")
        ->assertOk()->assertJsonPath('data.store_name', $store->name)
        ->assertJsonMissingPath('data.customer_phone');
    $claimed = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/claim-links/{$token}/claim", ['confirmed' => true])
        ->assertOk()->assertJsonPath('ret', 200);
    $copyId = $claimed->json('data.outfit_id');
    expect($copyId)->not->toBe($outfit->id);
    expect(Outfit::query()->findOrFail($copyId)->items()->first()->item_snapshot)->toBe(['category' => 'top', 'color' => 'blue']);
    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/claim-links/{$token}/claim", ['confirmed' => true])
        ->assertOk()->assertJsonPath('data.outfit_id', $copyId);
    $this->actingAs($otherCustomer, 'sanctum')
        ->postJson("/api/customer/claim-links/{$token}/claim", ['confirmed' => true])
        ->assertOk()->assertJsonPath('ret', 409);
    expect(ServiceClaim::query()->where('service_id', $service->id)->count())->toBe(1);
});

test('claim preview requires a logged-in customer account', function () {
    $token = str_repeat('c', 64);
    $service = ServiceRecord::factory()->create([
        'store_id' => Store::factory(),
        'created_by_employee_id' => Employee::factory(),
    ]);
    ServiceClaimLink::factory()->create([
        'service_id' => $service->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDay(),
    ]);

    $this->getJson("/api/customer/claim-links/{$token}")
        ->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs(Employee::factory()->create(), 'sanctum')
        ->getJson("/api/customer/claim-links/{$token}")
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs(Customer::factory()->create(), 'sanctum')
        ->getJson("/api/customer/claim-links/{$token}")
        ->assertOk()->assertJsonPath('ret', 200);
});

test('a new link revokes the old one and only its creating employee can manage a service', function () {
    $owner = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $outsider = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $owner->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $colleague->id]);
    StoreMembership::factory()->create(['store_id' => $otherStore->id, 'employee_id' => $outsider->id]);
    $service = ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $owner->id]);
    $colleagueService = ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $colleague->id]);
    Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $owner->id, 'service_id' => $service->id, 'status' => 'saved',
    ]);

    $this->actingAs($owner, 'sanctum')->getJson('/api/employee/services?per_page=20')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $service->id);
    $this->actingAs($colleague, 'sanctum')->getJson('/api/employee/services?per_page=20')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $colleagueService->id);
    $this->actingAs($colleague, 'sanctum')->getJson("/api/employee/services/{$service->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($colleague, 'sanctum')
        ->postJson("/api/employee/services/{$service->id}/claim-links", ['expires_at' => now()->addDay()->toISOString()])
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($outsider, 'sanctum')->getJson("/api/employee/services/{$service->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')
        ->postJson("/api/employee/services/{$service->id}/claim-links", ['expires_at' => now()->addDays(8)->toISOString()])
        ->assertOk()->assertJsonPath('ret', 422);

    $first = $this->actingAs($owner, 'sanctum')
        ->postJson("/api/employee/services/{$service->id}/claim-links", ['expires_at' => now()->addDay()->toISOString()])
        ->assertOk();
    $second = $this->actingAs($owner, 'sanctum')
        ->postJson("/api/employee/services/{$service->id}/claim-links", ['expires_at' => now()->addDay()->toISOString()])
        ->assertOk();
    expect(ServiceClaimLink::query()->findOrFail($first->json('data.link_id'))->revoked_at)->not->toBeNull();
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/claim-links/'.$first->json('data.token'))
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($colleague, 'sanctum')
        ->deleteJson("/api/employee/services/{$service->id}/claim-links/".$second->json('data.link_id'))
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')
        ->deleteJson("/api/employee/services/{$service->id}/claim-links/".$second->json('data.link_id'))
        ->assertOk()->assertJsonPath('data.revoked', true);
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/claim-links/'.$second->json('data.token'))
        ->assertOk()->assertJsonPath('ret', 404);
});
