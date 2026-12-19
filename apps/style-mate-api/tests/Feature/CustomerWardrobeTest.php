<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Garment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer cannot create a garment without an image', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'manual', 'title' => '测试衣物',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a customer can create a pictured garment with taxonomy lists and filter only their wardrobe', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('outerwear.png'));
    Garment::factory()->create(['category' => 'tops']);
    $seasonIds = taxonomyOptionIds('season', ['winter']);
    $occasionIds = taxonomyOptionIds('occasion', ['daily']);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'manual', 'title' => '测试衣物',
            'season_ids' => $seasonIds,
            'occasion_ids' => $occasionIds,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.image_ref', $imageRef)
        ->assertJsonPath('data.garment.season_ids', $seasonIds)
        ->assertJsonPath('data.garment.seasons', ['winter'])
        ->assertJsonPath('data.garment.season_labels', ['冬季'])
        ->assertJsonPath('data.garment.occasion_ids', $occasionIds)
        ->assertJsonPath('data.garment.occasions', ['daily'])
        ->assertJsonPath('data.garment.occasion_labels', ['日常']);

    $garmentId = $created->json('data.garment.id');

    $this->assertDatabaseHas('garments', ['id' => $garmentId, 'customer_id' => $customer->id, 'store_id' => null]);
    $this->assertDatabaseHas('garment_season', ['garment_id' => $garmentId, 'taxonomy_item_id' => $seasonIds[0]]);
    $this->assertDatabaseHas('garment_occasion', ['garment_id' => $garmentId, 'taxonomy_item_id' => $occasionIds[0]]);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/wardrobe/items/{$garmentId}")
        ->assertOk()
        ->assertJsonPath('data.garment.season_ids', $seasonIds)
        ->assertJsonPath('data.garment.seasons', ['winter'])
        ->assertJsonPath('data.garment.season_labels', ['冬季'])
        ->assertJsonPath('data.garment.occasion_ids', $occasionIds)
        ->assertJsonPath('data.garment.occasions', ['daily'])
        ->assertJsonPath('data.garment.occasion_labels', ['日常']);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/wardrobe/items?season_id={$seasonIds[0]}")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $garmentId);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/wardrobe/items?occasion_id={$occasionIds[0]}")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $garmentId);
});

test('a customer can update and clear garment season and occasion ids', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);
    $springId = taxonomyOptionId('season', 'spring');
    $summerId = taxonomyOptionId('season', 'summer');
    $workId = taxonomyOptionId('occasion', 'work');

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", [
            'season_ids' => [$springId],
            'occasion_ids' => [$workId],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.season_ids', [$springId])
        ->assertJsonPath('data.garment.seasons', ['spring'])
        ->assertJsonPath('data.garment.season_labels', ['春季'])
        ->assertJsonPath('data.garment.occasion_ids', [$workId])
        ->assertJsonPath('data.garment.occasions', ['work'])
        ->assertJsonPath('data.garment.occasion_labels', ['通勤']);

    $this->assertDatabaseHas('garment_season', ['garment_id' => $garment->id, 'taxonomy_item_id' => $springId]);
    $this->assertDatabaseHas('garment_occasion', ['garment_id' => $garment->id, 'taxonomy_item_id' => $workId]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", [
            'season_ids' => [$summerId],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.season_ids', [$summerId])
        ->assertJsonPath('data.garment.seasons', ['summer'])
        ->assertJsonPath('data.garment.occasion_ids', [$workId])
        ->assertJsonPath('data.garment.occasions', ['work']);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", [
            'season_ids' => [],
            'occasion_ids' => [],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.season_ids', [])
        ->assertJsonPath('data.garment.seasons', [])
        ->assertJsonPath('data.garment.season_labels', [])
        ->assertJsonPath('data.garment.occasion_ids', [])
        ->assertJsonPath('data.garment.occasions', [])
        ->assertJsonPath('data.garment.occasion_labels', []);

    $this->assertDatabaseCount('garment_season', 0);
    $this->assertDatabaseCount('garment_occasion', 0);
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
        ->patchJson("/api/customer/wardrobe/items/{$otherGarment->id}", ['color_id' => taxonomyOptionId('color', 'red')])
        ->assertOk()
        ->assertJsonPath('ret', 404);

    expect($otherGarment->fresh()->color)->not->toBe('red');
});

test('a customer can update and delete only their own garment', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", ['color_id' => taxonomyOptionId('color', 'green'), 'customer_id' => 999])
        ->assertOk()
        ->assertJsonPath('data.garment.color', 'green')
        ->assertJsonPath('data.garment.customer_id', $customer->id);

    $this->actingAs($customer, 'sanctum')
        ->deleteJson("/api/customer/wardrobe/items/{$garment->id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect($garment->fresh()->trashed())->toBeTrue();
});

test('a historical pictureless garment can be updated with an image but not treated as new input', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => null]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.image_ref', $imageRef);

    expect($garment->fresh()->recognition_task_id)->toBeNull();
});

test('a customer cannot clear a garment image with a null update', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/wardrobe/items/{$garment->id}", ['image_ref' => null])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    expect($garment->fresh()->image_ref)->toBe($imageRef);
});

test('a customer cannot confirm another customer recognition task', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $otherCustomer->id,
        'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'recognition', 'title' => '测试衣物',
            'recognition_task_id' => $task->id,
            'image_ref' => $imageRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a customer cannot confirm recognition with a different original image', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $originalRef = storeTestImage(UploadedFile::fake()->image('original.png'));
    $replacementRef = storeTestImage(UploadedFile::fake()->image('replacement.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'status' => 'succeeded',
        'input' => ['image_ref' => $originalRef],
        'result' => ['category' => 'outerwear'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'outerwear'),
            'source' => 'recognition', 'title' => '测试衣物',
            'recognition_task_id' => $task->id,
            'image_ref' => $replacementRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a customer can use an uploaded image without checking its former purpose', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = $this->actingAs($customer, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('person.png'), 'purpose' => 'try_on',
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', ['category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.image_ref', $imageRef);

    $this->assertDatabaseHas('garments', ['customer_id' => $customer->id, 'image_ref' => $imageRef]);
});

test('a confirmed recognition task cannot be reused after its garment is deleted', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null,
        'task_type' => 'recognition', 'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef], 'result' => ['category' => 'outerwear'],
    ]);
    $input = [
        'category_id' => taxonomyOptionId('category', 'outerwear'), 'source' => 'recognition', 'title' => '测试衣物',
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

test('a customer can store and update a garment gender and top role', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('top.png'));

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef,
            'gender' => 'female', 'top_role' => 'inner',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.gender', 'female')
        ->assertJsonPath('data.garment.top_role', 'inner');

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/wardrobe/items/'.$created->json('data.garment.id'), [
            'gender' => 'unisex', 'top_role' => 'both',
        ])
        ->assertOk()
        ->assertJsonPath('data.garment.gender', 'unisex')
        ->assertJsonPath('data.garment.top_role', 'both');
});

test('a customer garment rejects invalid gender and role values without guessing them', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('top.png'));

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef, 'gender' => 'other',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'bottoms'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $imageRef, 'top_role' => 'base',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('garments', 0);
});

test('a confirmed recognition task keeps the chosen garment gender and top role', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('top.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null,
        'task_type' => 'recognition', 'status' => 'succeeded',
        'input' => ['image_ref' => $imageRef],
        'result' => ['attributes' => ['category' => 'tops', 'gender' => 'female', 'top_role' => 'inner']],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'recognition', 'title' => '测试衣物', 'recognition_task_id' => $task->id,
            'image_ref' => $imageRef, 'gender' => 'female', 'top_role' => 'inner',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.gender', 'female')
        ->assertJsonPath('data.garment.top_role', 'inner');
});
