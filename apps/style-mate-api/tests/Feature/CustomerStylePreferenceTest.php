<?php

use App\Models\Customer;
use App\Models\CustomerStylePreference;
use App\Models\Employee;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('a customer without preferences receives empty optional values', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/system/preferences')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.preferences.styles', [])
        ->assertJsonPath('data.preferences.budget_max', null);

    $this->assertDatabaseCount('customer_style_preferences', 0);
});

test('a customer can partially update only their own preferences', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    CustomerStylePreference::factory()->create([
        'customer_id' => $customer->id,
        'styles' => ['minimal'],
        'seasons' => ['winter'],
    ]);
    CustomerStylePreference::factory()->create([
        'customer_id' => $otherCustomer->id,
        'styles' => ['classic'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/system/preferences', [
            'preferred_color_ids' => taxonomyOptionIds('color', ['blue']),
            'budget_max' => 120.50,
            'customer_id' => $otherCustomer->id,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.preferences.styles', ['minimal'])
        ->assertJsonPath('data.preferences.seasons', ['winter'])
        ->assertJsonPath('data.preferences.preferred_colors', ['blue'])
        ->assertJsonPath('data.preferences.budget_max', '120.50');

    $this->assertDatabaseHas('customer_style_preferences', [
        'customer_id' => $customer->id,
        'budget_max' => 120.50,
    ]);
    expect($otherCustomer->stylePreference->styles)->toBe(['classic']);
});

test('a customer can clear arrays and budget without deleting the preference row', function () {
    $customer = Customer::factory()->create();
    CustomerStylePreference::factory()->create([
        'customer_id' => $customer->id,
        'styles' => ['casual'],
        'budget_max' => 50,
    ]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/system/preferences', [
            'styles' => null,
            'budget_max' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.preferences.styles', [])
        ->assertJsonPath('data.preferences.budget_max', null);

    $this->assertDatabaseCount('customer_style_preferences', 1);
    expect($customer->stylePreference->styles)->toBe([]);
});

test('an employee receives 403 and cannot read customer preferences', function () {
    $employee = Employee::factory()->create();
    CustomerStylePreference::factory()->create(['styles' => ['private']]);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/customer/system/preferences')
        ->assertOk()
        ->assertJsonPath('ret', 403)
        ->assertJsonMissing(['private']);

    $this->actingAs($employee, 'sanctum')
        ->patchJson('/api/customer/system/preferences', ['styles' => ['stolen']])
        ->assertOk()
        ->assertJsonPath('ret', 403);

    $this->assertDatabaseCount('customer_style_preferences', 1);
});

test('a disabled customer receives 403 and cannot update preferences', function () {
    $customer = Customer::factory()->create(['status' => 'disabled']);

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/system/preferences', ['styles' => ['casual']])
        ->assertOk()
        ->assertJsonPath('ret', 403);

    $this->assertDatabaseCount('customer_style_preferences', 0);
});

test('a negative budget receives 422 without creating preferences', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/system/preferences', ['budget_max' => -1])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '预算上限不能小于 0。');

    $this->assertDatabaseCount('customer_style_preferences', 0);
});
