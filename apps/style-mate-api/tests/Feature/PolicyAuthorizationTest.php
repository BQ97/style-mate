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
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(LazilyRefreshDatabase::class);

test('garment policy separates personal clothes, store clothes and authorized store products', function () {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $personal = Garment::factory()->create(['customer_id' => $customer->id]);
    $product = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'source' => 'store_product', 'sale_status' => 'available',
    ]);

    expect(Gate::forUser($customer)->inspect('view', $personal)->allowed())->toBeTrue();
    expect(Gate::forUser($other)->inspect('view', $personal)->status())->toBe(404);
    expect(Gate::forUser($employee)->inspect('view', $personal)->status())->toBe(404);
    expect(Gate::forUser($employee)->inspect('update', $product)->allowed())->toBeTrue();
    expect(Gate::forUser($customer)->inspect('view', $product)->status())->toBe(404);
    expect(Gate::forUser($customer)->inspect('update', $product)->status())->toBe(404);

    $service = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $link = ServiceClaimLink::factory()->create(['service_id' => $service->id]);
    ServiceClaim::factory()->create(['service_id' => $service->id, 'claim_link_id' => $link->id, 'customer_id' => $customer->id]);

    expect(Gate::forUser($customer)->inspect('view', $product)->allowed())->toBeTrue();
    expect(Gate::forUser($customer)->inspect('update', $product)->status())->toBe(404);
});

test('outfit policy keeps employee outfits private to their creator', function () {
    $creator = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $outsider = Employee::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $creator->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $outsider->id, 'store_id' => $otherStore->id]);
    $outfit = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $creator->id,
    ]);

    expect(Gate::forUser($creator)->inspect('update', $outfit)->allowed())->toBeTrue();
    expect(Gate::forUser($colleague)->inspect('view', $outfit)->status())->toBe(404);
    $outfit->update(['status' => 'saved']);
    expect(Gate::forUser($creator)->inspect('view', $outfit)->allowed())->toBeTrue();
    expect(Gate::forUser($creator)->inspect('save', $outfit)->allowed())->toBeTrue();
    expect(Gate::forUser($colleague)->inspect('view', $outfit)->status())->toBe(404);
    expect(Gate::forUser($colleague)->inspect('update', $outfit)->status())->toBe(404);
    expect(Gate::forUser($colleague)->inspect('save', $outfit)->status())->toBe(404);
    expect(Gate::forUser($outsider)->inspect('view', $outfit)->status())->toBe(404);
});

test('AI task policy limits results to their creator and current store', function () {
    $creator = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $creator->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $task = AiTask::factory()->create([
        'created_by_employee_id' => $creator->id, 'created_by_customer_id' => null,
        'store_id' => $store->id, 'task_type' => 'try_on',
    ]);

    expect(Gate::forUser($creator)->inspect('view', $task)->allowed())->toBeTrue();
    expect(Gate::forUser($creator)->inspect('delete', $task)->allowed())->toBeTrue();
    expect(Gate::forUser($colleague)->inspect('view', $task)->status())->toBe(404);
    expect(Gate::forUser(Manager::factory()->create())->inspect('view', $task)->allowed())->toBeTrue();
    StoreMembership::query()->where('employee_id', $creator->id)->update(['status' => 'removed']);
    expect(Gate::forUser($creator)->inspect('view', $task)->status())->toBe(404);

    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $personalTask = AiTask::factory()->create(['created_by_customer_id' => $customer->id]);

    expect(Gate::forUser($customer)->inspect('view', $personalTask)->allowed())->toBeTrue();
    expect(Gate::forUser($otherCustomer)->inspect('view', $personalTask)->status())->toBe(404);
    expect(Gate::forUser($customer)->inspect('delete', $personalTask)->status())->toBe(404);
});

test('only an active manager can administer the current store membership', function () {
    $manager = Employee::factory()->create(['role' => 'store_manager']);
    $employee = Employee::factory()->create();
    $store = Store::factory()->create(['created_by_employee_id' => $manager->id]);
    $membership = StoreMembership::factory()->create(['employee_id' => $manager->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);

    expect(Gate::forUser($manager)->allows('manage', $membership))->toBeTrue();
    expect(Gate::forUser($employee)->allows('manage', $membership))->toBeFalse();
    $membership->update(['status' => 'removed']);
    expect(Gate::forUser($manager)->allows('manage', $membership))->toBeFalse();
});

test('service record policy limits records and claim links to their creating employee', function () {
    $owner = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $owner->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $local = ServiceRecord::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $owner->id]);
    $foreign = ServiceRecord::factory()->create(['store_id' => Store::factory(), 'created_by_employee_id' => $owner->id]);

    expect(Gate::forUser($owner)->inspect('view', $local)->allowed())->toBeTrue();
    expect(Gate::forUser($owner)->inspect('manageClaimLinks', $local)->allowed())->toBeTrue();
    expect(Gate::forUser($colleague)->inspect('view', $local)->status())->toBe(404);
    expect(Gate::forUser($colleague)->inspect('manageClaimLinks', $local)->status())->toBe(404);
    expect(Gate::forUser($owner)->inspect('view', $foreign)->status())->toBe(404);
    expect(Gate::forUser($owner)->inspect('manageClaimLinks', $foreign)->status())->toBe(404);
});

test('policy denial preserves the API 404 response contract', function () {
    config()->set('app.debug', false);
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create();
    Route::middleware('api')->get('/api/policy-denial-probe', function () use ($garment): array {
        Gate::authorize('view', $garment);

        return [200, []];
    });

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/policy-denial-probe')
        ->assertOk()
        ->assertExactJson(['ret' => 404, 'data' => null, 'msg' => 'Not Found']);
});
