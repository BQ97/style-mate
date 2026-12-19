<?php

use App\Models\AiTask;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('an employee cannot create a garment without an uploaded image', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'),
            'source' => 'manual', 'title' => '测试衣物',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('an active store employee can create and list only their store garments', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));
    $categoryId = taxonomyOptionId('category', 'tops');
    $seasonIds = taxonomyOptionIds('season', ['winter']);
    $occasionIds = taxonomyOptionIds('occasion', ['work']);
    Garment::factory()->create(['category' => 'other', 'store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory()]);
    Garment::factory()->create(['category' => 'other']);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', [
            'category_id' => $categoryId,
            'source' => 'manual', 'title' => '测试衣物',
            'color_id' => taxonomyOptionId('color', 'blue'),
            'season_ids' => $seasonIds,
            'occasion_ids' => $occasionIds,
            'store_id' => 999,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.store_id', $store->id)
        ->assertJsonPath('data.garment.season_ids', $seasonIds)
        ->assertJsonPath('data.garment.seasons', ['winter'])
        ->assertJsonPath('data.garment.season_labels', ['冬季'])
        ->assertJsonPath('data.garment.occasion_ids', $occasionIds)
        ->assertJsonPath('data.garment.occasions', ['work'])
        ->assertJsonPath('data.garment.occasion_labels', ['通勤']);

    $this->assertDatabaseHas('garments', [
        'id' => $created->json('data.garment.id'),
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/wardrobe/items?category_id={$categoryId}&season_id={$seasonIds[0]}&occasion_id={$occasionIds[0]}")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $created->json('data.garment.id'));
});

test('same-store colleagues share store wardrobe garments', function () {
    $creator = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $creator->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null,
        'created_by_employee_id' => $creator->id,
        'image_ref' => 'garments/store-shared.png',
    ]);

    $this->actingAs($colleague, 'sanctum')
        ->getJson('/api/employee/wardrobe/items?per_page=20')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $garment->id);

    $this->actingAs($colleague, 'sanctum')
        ->getJson("/api/employee/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($colleague, 'sanctum')
        ->patchJson("/api/employee/wardrobe/items/{$garment->id}", [
            'color_id' => taxonomyOptionId('color', 'red'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    expect($garment->fresh()->created_by_employee_id)->toBe($creator->id);
});

test('an employee without active membership receives 403 for store wardrobe reads and writes', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'status' => 'removed']);
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/wardrobe/items')
        ->assertOk()
        ->assertJsonPath('ret', 403);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', ['category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 403);

    $this->assertDatabaseCount('garments', 0);
});

test('an employee receives 404 for a garment belonging to another store', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $otherGarment = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory()]);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/wardrobe/items/{$otherGarment->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($employee, 'sanctum')
        ->patchJson("/api/employee/wardrobe/items/{$otherGarment->id}", ['color_id' => taxonomyOptionId('color', 'red')])
        ->assertOk()
        ->assertJsonPath('ret', 404);

    expect($otherGarment->fresh()->color)->not->toBe('red');
});

test('an employee can read and update a garment in their current store without changing ownership', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id]);
    $seasonIds = taxonomyOptionIds('season', ['winter']);
    $occasionIds = taxonomyOptionIds('occasion', ['daily']);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('data.garment.id', $garment->id);

    $this->actingAs($employee, 'sanctum')
        ->patchJson("/api/employee/wardrobe/items/{$garment->id}", [
            'color_id' => taxonomyOptionId('color', 'blue'),
            'season_ids' => $seasonIds,
            'occasion_ids' => $occasionIds,
            'store_id' => 999,
            'created_by_employee_id' => 999,
        ])
        ->assertOk()
        ->assertJsonPath('data.garment.color', 'blue')
        ->assertJsonPath('data.garment.store_id', $store->id)
        ->assertJsonPath('data.garment.season_ids', $seasonIds)
        ->assertJsonPath('data.garment.seasons', ['winter'])
        ->assertJsonPath('data.garment.season_labels', ['冬季'])
        ->assertJsonPath('data.garment.occasion_ids', $occasionIds)
        ->assertJsonPath('data.garment.occasions', ['daily'])
        ->assertJsonPath('data.garment.occasion_labels', ['日常']);

    $this->assertDatabaseHas('garments', [
        'id' => $garment->id,
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'color_id' => taxonomyOptionId('color', 'blue'),
    ]);
    $this->assertDatabaseHas('garment_season', ['garment_id' => $garment->id, 'taxonomy_item_id' => $seasonIds[0]]);
    $this->assertDatabaseHas('garment_occasion', ['garment_id' => $garment->id, 'taxonomy_item_id' => $occasionIds[0]]);
});

test('an employee can store and update garment gender and top role', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('jacket.png'));

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef,
            'gender' => 'male', 'top_role' => 'outer',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.gender', 'male')
        ->assertJsonPath('data.garment.top_role', 'outer');

    $this->actingAs($employee, 'sanctum')
        ->patchJson('/api/employee/wardrobe/items/'.$created->json('data.garment.id'), [
            'gender' => 'unisex', 'top_role' => 'both',
        ])
        ->assertOk()
        ->assertJsonPath('data.garment.gender', 'unisex')
        ->assertJsonPath('data.garment.top_role', 'both');
});

test('an employee cannot clear a garment image with a null update', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));
    $garment = Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'image_ref' => $imageRef,
    ]);

    $this->actingAs($employee, 'sanctum')
        ->patchJson("/api/employee/wardrobe/items/{$garment->id}", ['image_ref' => null])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    expect($garment->fresh()->image_ref)->toBe($imageRef);
});

test('a store product can be filtered by sale state and price without listing other garments', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $product = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'source' => 'store_product', 'title' => '门店上衣', 'price' => 80, 'sale_status' => 'available']);
    Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'source' => 'manual']);
    Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory(), 'source' => 'store_product', 'price' => 80]);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/products?min_price=70&max_price=90&sale_status=available')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $product->id)
        ->assertJsonPath('data.data.0.title', '门店上衣');
});

test('an employee can assign another employee image to a store garment', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = $this->actingAs($otherEmployee, 'sanctum')->post('/api/employee/system/upload', [
        'file' => UploadedFile::fake()->image('coat.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', ['category_id' => taxonomyOptionId('category', 'outerwear'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.image_ref', $imageRef);

    $this->assertDatabaseHas('garments', ['store_id' => $store->id, 'image_ref' => $imageRef]);
});

test('deleting a garment preserves the saved outfit item snapshot', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id]);
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'item_snapshot' => ['category' => 'tops', 'color' => 'blue']]);

    $this->actingAs($employee, 'sanctum')
        ->deleteJson("/api/employee/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    expect($garment->fresh()->trashed())->toBeTrue();
    expect($outfit->items()->first()->item_snapshot)->toBe(['category' => 'tops', 'color' => 'blue']);
});

test('a successful recognition task can be confirmed only once by its employee', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id,
        'created_by_customer_id' => null,
        'store_id' => $store->id,
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);
    $body = ['category_id' => taxonomyOptionId('category', 'outerwear'), 'source' => 'recognition', 'title' => '测试衣物', 'recognition_task_id' => $task->id, 'image_ref' => $imageRef];

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', $body)
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.recognition_task_id', $task->id);
    $garmentId = $created->json('data.garment.id');

    $colleague = Employee::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $this->actingAs($colleague, 'sanctum')
        ->getJson('/api/employee/wardrobe/items?per_page=20')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $garmentId);
    $this->actingAs($colleague, 'sanctum')
        ->getJson("/api/employee/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', $body)
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 1);
});

test('an employee cannot link a recognition task from another store', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id,
        'created_by_customer_id' => null,
        'store_id' => $otherStore->id,
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'manual', 'title' => '测试衣物',
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a recognized store product keeps its sale state and product filtering', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id,
        'created_by_customer_id' => null,
        'store_id' => $store->id,
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'store_product', 'title' => '测试衣物',
            'sale_status' => 'available',
            'price' => 80,
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.source', 'store_product')
        ->assertJsonPath('data.garment.sale_status', 'available');

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/products?min_price=70&max_price=90&sale_status=available')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $created->json('data.garment.id'));
});
