<?php

use App\Models\Customer;
use App\Models\Garment;
use App\Models\Outfit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('accepts an outfit as the only try-on source', function () {
    $customer = Customer::factory()->create();
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'person_image_ref' => 'customers/1/person/portrait.png',
        ])
        ->assertOk();

    expect(in_array($response->json('ret'), [200, 501], true))->toBeTrue();
});

test('rejects missing, conflicting and duplicate try-on sources', function () {
    $customer = Customer::factory()->create();
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', ['person_image_ref' => 'customers/1/person/portrait.png'])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'garment_ids' => [$garment->id],
            'person_image_ref' => 'customers/1/person/portrait.png',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id, $garment->id],
            'person_image_ref' => 'customers/1/person/portrait.png',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});
