<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Garment;
use App\Models\GarmentTaxonomyItem;
use App\Models\Manager;
use App\Support\GarmentTaxonomy;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('customers can save only active garment taxonomy option ids', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $manager = Manager::factory()->create();
    $taxonomy = app(GarmentTaxonomy::class)->present();
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/garment-taxonomy')
        ->assertOk()->assertJsonPath('data.taxonomy.version.number', $taxonomy['version']['number'])
        ->assertJsonPath('data.taxonomy.colors.0.code', 'black')
        ->assertJsonPath('data.taxonomy.categories.0.subcategories.0.code', 'tshirt')
        ->assertJsonPath('data.taxonomy.categories.0.subcategories.0.label', 'T恤');

    $categoryId = taxonomyOptionId('category', 'tops');
    $subcategoryId = taxonomyOptionId('subcategory', 'shirt');
    $colorId = taxonomyOptionId('color', 'blue');

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => $categoryId,
        'subcategory_id' => $subcategoryId,
        'color_id' => $colorId,
        'secondary_color_id' => taxonomyOptionId('color', 'beige'),
        'pattern_id' => taxonomyOptionId('pattern', 'floral'),
        'season_ids' => taxonomyOptionIds('season', ['winter']),
        'occasion_ids' => taxonomyOptionIds('occasion', ['work']),
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->assertDatabaseHas('garments', [
        'id' => $created->json('data.garment.id'),
        'category_id' => $categoryId,
        'subcategory_id' => $subcategoryId,
        'color_id' => $colorId,
        'taxonomy_version_id' => $taxonomy['version']['id'],
    ]);
    expect($created->json('data.garment.category'))->toBe('tops')
        ->and($created->json('data.garment.category_id'))->toBe($categoryId)
        ->and($created->json('data.garment.category_label'))->toBe('上衣')
        ->and($created->json('data.garment.subcategory_id'))->toBe($subcategoryId)
        ->and($created->json('data.garment.subcategory_label'))->toBe('衬衫');

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => 999999,
        'color_id' => taxonomyOptionId('color', 'blue'),
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => $categoryId,
        'subcategory_id' => taxonomyOptionId('subcategory', 'skirt'),
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 422);
});

test('an option referenced by a garment cannot be physically deleted', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    Garment::factory()->create(['customer_id' => $customer->id, 'store_id' => null, 'color' => 'blue']);
    $colorId = taxonomyOptionId('color', 'blue');

    $this->actingAs($manager, 'sanctum')
        ->deleteJson('/api/admin/garment-taxonomy/tags/'.$colorId)
        ->assertOk()->assertJsonPath('ret', 409)
        ->assertJsonPath('data.references.0.resource', 'garments')
        ->assertJsonPath('data.references.0.count', 1);

    expect(GarmentTaxonomyItem::query()->find($colorId))->not->toBeNull();
});

test('an option referenced by AI task history cannot be physically deleted', function () {
    $manager = Manager::factory()->create();
    AiTask::factory()->create([
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'result' => ['attributes' => ['color' => 'blue']],
    ]);
    $colorId = taxonomyOptionId('color', 'blue');

    $this->actingAs($manager, 'sanctum')
        ->deleteJson('/api/admin/garment-taxonomy/tags/'.$colorId)
        ->assertOk()->assertJsonPath('ret', 409)
        ->assertJsonPath('data.references.0.resource', 'ai_tasks');

    expect(GarmentTaxonomyItem::query()->find($colorId))->not->toBeNull();
});

test('admin label updates are used by garment output and prompt options', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $colorId = taxonomyOptionId('color', 'blue');

    $this->actingAs($manager, 'sanctum')
        ->patchJson('/api/admin/garment-taxonomy/tags/'.$colorId, ['label' => '天蓝色'])
        ->assertOk()->assertJsonPath('ret', 200);

    $garment = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('category', 'tops'),
        'color_id' => $colorId,
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('tops.png')),
    ])->assertOk()->assertJsonPath('ret', 200);

    expect($garment->json('data.garment.color_label'))->toBe('天蓝色')
        ->and(app(GarmentTaxonomy::class)->promptLabels()['color']['blue'])->toBe('天蓝色');
});

test('inactive and wrong-type option ids cannot be saved on a garment', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $colorId = taxonomyOptionId('color', 'blue');
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));

    $this->actingAs($manager, 'sanctum')
        ->patchJson('/api/admin/garment-taxonomy/tags/'.$colorId, ['status' => 'inactive'])
        ->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('category', 'tops'),
        'color_id' => $colorId,
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('color', 'red'),
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 422);
});

test('a subcategory referenced by a garment cannot move to another category', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $topsId = taxonomyOptionId('category', 'tops');
    $bottomsId = taxonomyOptionId('category', 'bottoms');
    $shirtId = taxonomyOptionId('subcategory', 'shirt');

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => $topsId,
        'subcategory_id' => $shirtId,
        'color_id' => taxonomyOptionId('color', 'blue'),
        'source' => 'manual', 'title' => '测试衣物',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('shirt.png')),
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($manager, 'sanctum')
        ->patchJson('/api/admin/garment-taxonomy/categories/'.$shirtId, ['parent_id' => $bottomsId])
        ->assertOk()->assertJsonPath('ret', 422);

    expect(GarmentTaxonomyItem::query()->findOrFail($shirtId)->parent_id)->toBe($topsId);
});

test('a subcategory cannot use an inactive category as its parent', function () {
    $manager = Manager::factory()->create();
    $topsId = taxonomyOptionId('category', 'tops');
    $bottomsId = taxonomyOptionId('category', 'bottoms');
    $shirtId = taxonomyOptionId('subcategory', 'shirt');

    $this->actingAs($manager, 'sanctum')
        ->patchJson('/api/admin/garment-taxonomy/categories/'.$bottomsId, ['status' => 'inactive'])
        ->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($manager, 'sanctum')
        ->patchJson('/api/admin/garment-taxonomy/categories/'.$shirtId, ['parent_id' => $bottomsId])
        ->assertOk()->assertJsonPath('ret', 422);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/admin/garment-taxonomy/categories', [
            'type' => 'subcategory',
            'parent_id' => $bottomsId,
            'code' => 'inactive_parent_child',
            'label' => '停用父级下的二级分类',
        ])
        ->assertOk()->assertJsonPath('ret', 422);

    expect(GarmentTaxonomyItem::query()->findOrFail($shirtId)->parent_id)->toBe($topsId)
        ->and(GarmentTaxonomyItem::query()->where('code', 'inactive_parent_child')->exists())->toBeFalse();
});

test('deleting an option keeps an older taxonomy version readable', function () {
    $manager = Manager::factory()->create();
    $taxonomy = app(GarmentTaxonomy::class);
    $oldVersionId = $taxonomy->publishedVersionId();
    $colorId = taxonomyOptionId('color', 'blue');

    AiTask::factory()->create([
        'task_type' => 'recognition',
        'status' => 'pending',
        'taxonomy_version_id' => $oldVersionId,
    ]);

    $this->actingAs($manager, 'sanctum')
        ->deleteJson('/api/admin/garment-taxonomy/tags/'.$colorId)
        ->assertOk()->assertJsonPath('ret', 200);

    expect(GarmentTaxonomyItem::query()->find($colorId))->toBeNull()
        ->and($taxonomy->promptLabels($oldVersionId)['color']['blue'] ?? null)->toBe('蓝色')
        ->and($taxonomy->optionDetails($oldVersionId)['color']['blue']['id'])->toBe($colorId)
        ->and($taxonomy->optionIndex($oldVersionId)['color']['ids'])->toContain($colorId)
        ->and($taxonomy->optionIndex()['color']['ids'])->not->toContain($colorId)
        ->and($taxonomy->promptLabels()['color'])->not->toHaveKey('blue');
});

test('category reference precheck matches the deletion result', function () {
    $manager = Manager::factory()->create();
    $topsId = taxonomyOptionId('category', 'tops');

    $referencesResponse = $this->actingAs($manager, 'sanctum')
        ->getJson('/api/admin/garment-taxonomy/categories/'.$topsId.'/references')
        ->assertOk()->assertJsonPath('ret', 200);

    $references = $referencesResponse->json('data.references');
    $subcategories = collect($references)->firstWhere('resource', 'subcategories');

    expect($subcategories)->not->toBeNull()
        ->and($subcategories['count'])->toBe(GarmentTaxonomyItem::query()->where('parent_id', $topsId)->count());

    $deleteResponse = $this->actingAs($manager, 'sanctum')
        ->deleteJson('/api/admin/garment-taxonomy/categories/'.$topsId)
        ->assertOk()->assertJsonPath('ret', 409);

    expect($deleteResponse->json('data.references'))->toBe($references)
        ->and(GarmentTaxonomyItem::query()->find($topsId))->not->toBeNull();
});
