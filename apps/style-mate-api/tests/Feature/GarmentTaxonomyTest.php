<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Garment;
use App\Models\Manager;
use App\Support\GarmentTaxonomy;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('customers can save only garment values from the published taxonomy version', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $manager = Manager::factory()->create();
    $taxonomy = app(GarmentTaxonomy::class)->present();
    $imageRef = storeTestImage(UploadedFile::fake()->image('tops.png'));

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/garment-taxonomy')
        ->assertOk()->assertJsonPath('data.taxonomy.version.number', 1)
        ->assertJsonPath('data.taxonomy.colors.0.code', 'black')
        ->assertJsonPath('data.taxonomy.categories.0.subcategories', []);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category' => 'tops',
        'subcategory' => 'custom-tailored',
        'color' => 'blue',
        'secondary_color' => 'beige',
        'pattern' => 'floral',
        'seasons' => ['winter'],
        'occasions' => ['work'],
        'source' => 'manual',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->assertDatabaseHas('garments', [
        'id' => $created->json('data.garment.id'),
        'taxonomy_version_id' => $taxonomy['version']['id'],
    ]);
    expect($created->json('data.garment.subcategory'))->toBe('custom-tailored');

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category' => 'linen',
        'color' => 'ultraviolet',
        'source' => 'manual',
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 422);
});

test('publishing a taxonomy cannot remove a value still used by a garment', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'color' => 'blue',
    ]);

    $option = fn (string $code): array => ['code' => $code, 'label' => $code];
    $rules = [
        'categories' => array_map($option, ['tops', 'bottoms', 'outerwear', 'dresses', 'shoes', 'accessories', 'other']),
        'colors' => array_map($option, ['black', 'white', 'gray', 'red', 'orange', 'yellow', 'green', 'purple', 'pink', 'brown', 'beige', 'other']),
        'patterns' => array_map($option, ['solid', 'striped', 'plaid', 'polka_dot', 'floral', 'geometric', 'animal', 'logo', 'other']),
        'seasons' => array_map($option, ['spring', 'summer', 'autumn', 'winter']),
        'occasions' => array_map($option, ['daily', 'work', 'formal', 'sport', 'outdoor', 'travel', 'party', 'home', 'other']),
    ];

    $this->actingAs($manager, 'sanctum')->putJson('/api/admin/garment-taxonomy', $rules)
        ->assertOk()->assertJsonPath('ret', 409)
        ->assertJsonPath('data.protected_options.0.type', 'color')
        ->assertJsonPath('data.protected_options.0.code', 'blue');

    expect($garment->fresh()->color)->toBe('blue')
        ->and(app(GarmentTaxonomy::class)->present()['version']['number'])->toBe(1);
});

test('publishing a taxonomy protects values retained in AI task history', function () {
    $manager = Manager::factory()->create();
    AiTask::factory()->create([
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'result' => ['attributes' => ['color' => 'blue']],
    ]);
    $published = app(GarmentTaxonomy::class)->present();
    $rules = [
        'categories' => $published['categories'],
        'colors' => array_values(array_filter($published['colors'], fn (array $item): bool => $item['code'] !== 'blue')),
        'patterns' => $published['patterns'],
        'seasons' => $published['seasons'],
        'occasions' => $published['occasions'],
    ];

    $this->actingAs($manager, 'sanctum')->putJson('/api/admin/garment-taxonomy', $rules)
        ->assertOk()->assertJsonPath('ret', 409)
        ->assertJsonPath('data.protected_options.0.type', 'color')
        ->assertJsonPath('data.protected_options.0.code', 'blue');

    expect(app(GarmentTaxonomy::class)->present()['version']['number'])->toBe(1);
});
