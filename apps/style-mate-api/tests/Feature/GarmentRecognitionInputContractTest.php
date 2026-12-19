<?php

use App\Models\AiTask;
use App\Models\Customer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('requires an uploaded image when saving a recognized garment', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'recognition', 'title' => '测试衣物',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('allows recognition source without a recognition task for a final submitted image', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'recognition', 'title' => '测试衣物',
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.source', 'recognition')
        ->assertJsonPath('data.garment.recognition_task_id', null);
});

test('rejects a pending recognition task when saving a recognized garment', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'input' => ['image_ref' => $imageRef]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'recognition', 'title' => '测试衣物',
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk();

    $response->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('allows a successful recognition task reference for manual garment entry', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'manual', 'title' => '测试衣物',
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.source', 'manual')
        ->assertJsonPath('data.garment.recognition_task_id', $task->id);
});
