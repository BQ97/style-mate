<?php

use App\Models\AiTask;
use App\Models\Customer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('requires a recognition task when saving a recognized garment', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category' => 'outerwear',
            'source' => 'recognition',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('rejects a pending recognition task when saving a recognized garment', function () {
    $customer = Customer::factory()->create();
    $task = AiTask::factory()->create(['created_by_customer_id' => $customer->id]);

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category' => 'outerwear',
            'source' => 'recognition',
            'recognition_task_id' => $task->id,
        ])
        ->assertOk();

    $response->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('rejects a recognition task reference for manual garment entry', function () {
    $customer = Customer::factory()->create();
    $task = AiTask::factory()->create(['created_by_customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category' => 'outerwear',
            'source' => 'manual',
            'recognition_task_id' => $task->id,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});
