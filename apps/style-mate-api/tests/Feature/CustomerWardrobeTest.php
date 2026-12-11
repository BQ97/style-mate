<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Garment;
use App\Support\PrivateImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer can create a pictureless garment and filter only their wardrobe', function () {
    $customer = Customer::factory()->create();
    Garment::factory()->create(['category' => 'tops']);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', ['category' => 'outerwear', 'source' => 'manual', 'seasons' => ['winter']])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.image_ref', null);

    $this->assertDatabaseHas('garments', ['id' => $created->json('data.garment.id'), 'customer_id' => $customer->id, 'store_id' => null]);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/wardrobe/items?season=winter')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $created->json('data.garment.id'));
});

test('a customer wardrobe returns the requested page with paginator metadata', function () {
    $customer = Customer::factory()->create();
    $older = Garment::factory()->create(['customer_id' => $customer->id]);
    $newer = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/wardrobe/items?per_page=1&current_page=2')
        ->assertOk()
        ->assertJsonPath('data.current_page', 2)
        ->assertJsonPath('data.per_page', 1)
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.last_page', 2)
        ->assertJsonPath('data.has_more', false)
        ->assertJsonPath('data.data.0.id', $older->id)
        ->assertJsonCount(1, 'data.data')
        ->assertJsonMissingPath('data.from')
        ->assertJsonMissingPath('data.pagination');

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/wardrobe/items?per_page=1&page=1')
        ->assertOk()
        ->assertJsonPath('data.current_page', 1)
        ->assertJsonPath('data.has_more', true)
        ->assertJsonPath('data.data.0.id', $newer->id);
});

test('a customer wardrobe rejects an invalid current page', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/wardrobe/items?current_page=0')
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('a customer cannot read or update another customer garment', function () {
    $customer = Customer::factory()->create();
    $otherGarment = Garment::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/wardrobe/items/{$otherGarment->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$otherGarment->id}", ['color' => 'red'])
        ->assertOk()
        ->assertJsonPath('ret', 404);

    expect($otherGarment->fresh()->color)->not->toBe('red');
});

test('a customer can update and delete only their own garment', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", ['color' => 'green', 'customer_id' => 999])
        ->assertOk()
        ->assertJsonPath('data.garment.color', 'green')
        ->assertJsonPath('data.garment.customer_id', $customer->id);

    $this->actingAs($customer, 'sanctum')
        ->deleteJson("/api/customer/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect($garment->fresh()->trashed())->toBeTrue();
});

test('a customer cannot confirm another customer recognition task', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $otherCustomer->id,
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category' => 'outerwear',
            'source' => 'recognition',
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a customer cannot confirm recognition with a different original image', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $originalRef = $images->store(UploadedFile::fake()->image('original.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $replacementRef = $images->store(UploadedFile::fake()->image('replacement.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'status' => 'succeeded',
        'input' => ['image_ref' => $originalRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category' => 'outerwear',
            'source' => 'recognition',
            'recognition_task_id' => $task->id,
            'image_ref' => $replacementRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a customer cannot use a person photo as a garment image', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('person.png'), 'customers', $customer->id, 'try_on')['file_ref'];

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', ['category' => 'tops', 'source' => 'manual', 'image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a confirmed recognition task cannot be reused after its garment is deleted', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null,
        'task_type' => 'recognition', 'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef], 'result' => ['category' => 'outerwear'],
    ]);
    $input = [
        'category' => 'outerwear', 'source' => 'recognition',
        'recognition_task_id' => $task->id, 'image_ref' => $imageRef,
    ];

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', $input)
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')
        ->deleteJson('/api/customer/wardrobe/items/'.$created->json('data.garment.id'))
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', $input)
        ->assertOk()->assertJsonPath('ret', 422);
    expect(Garment::withTrashed()->where('recognition_task_id', $task->id)->count())->toBe(1);
});
