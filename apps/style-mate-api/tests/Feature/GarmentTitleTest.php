<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('every garment source requires a trimmed title with at most 50 characters', function (string $actorType, string $source) {
    Storage::fake('public');
    $actor = $actorType === 'customer' ? Customer::factory()->create() : Employee::factory()->create();

    if ($actor instanceof Employee) {
        $store = Store::factory()->create();
        StoreMembership::factory()->create(['employee_id' => $actor->id, 'store_id' => $store->id]);
    }

    $path = "/api/{$actorType}/wardrobe/items";
    $input = ['category_id' => taxonomyOptionId('category', 'tops'), 'source' => $source,
        'image_ref' => storeTestImage(UploadedFile::fake()->image('top.png'))];

    foreach ([null, '   ', '　　'] as $title) {
        $this->actingAs($actor, 'sanctum')->postJson($path, [...$input, 'title' => $title])
            ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '衣物标题不能为空。');
    }

    $this->actingAs($actor, 'sanctum')->postJson($path, [...$input, 'title' => str_repeat('衣', 51)])
        ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '衣物标题的长度、数量或数值不能大于50。');
    $this->assertDatabaseCount('garments', 0);

    $created = $this->actingAs($actor, 'sanctum')->postJson($path, [...$input, 'title' => '  春季上衣  '])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.garment.title', '春季上衣');
    $this->assertDatabaseHas('garments', ['id' => $created->json('data.garment.id'), 'title' => '春季上衣']);

    $this->actingAs($actor, 'sanctum')->postJson($path, [...$input, 'title' => '　春季上衣　'])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.garment.title', '春季上衣');

    $this->actingAs($actor, 'sanctum')->postJson($path, [...$input, 'title' => str_repeat('衣', 50)])
        ->assertOk()->assertJsonPath('ret', 200);
})->with([
    'customer manual' => ['customer', 'manual'],
    'customer recognition' => ['customer', 'recognition'],
    'employee manual' => ['employee', 'manual'],
    'employee recognition' => ['employee', 'recognition'],
    'employee product' => ['employee', 'store_product'],
]);

test('garment titles appear in wardrobe reads and can be edited while legacy titles remain null', function (string $actorType) {
    $actor = $actorType === 'customer' ? Customer::factory()->create() : Employee::factory()->create();
    $attributes = ['customer_id' => $actor->id];

    if ($actor instanceof Employee) {
        $store = Store::factory()->create();
        StoreMembership::factory()->create(['employee_id' => $actor->id, 'store_id' => $store->id]);
        $attributes = ['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $actor->id];
    }

    $garment = Garment::factory()->create([...$attributes, 'title' => '原标题']);
    $legacy = Garment::factory()->create([...$attributes, 'title' => null]);
    $path = "/api/{$actorType}/wardrobe/items";

    $this->actingAs($actor, 'sanctum')->getJson($path)
        ->assertOk()->assertJsonPath('data.data.0.title', null)->assertJsonPath('data.data.1.title', '原标题');
    $this->actingAs($actor, 'sanctum')->getJson("{$path}/{$garment->id}")
        ->assertOk()->assertJsonPath('data.garment.title', '原标题');
    $this->actingAs($actor, 'sanctum')->getJson("{$path}/{$legacy->id}")
        ->assertOk()->assertJsonPath('data.garment.title', null);
    $this->actingAs($actor, 'sanctum')->patchJson("{$path}/{$garment->id}", ['title' => '  新标题  '])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.garment.title', '新标题');
    $this->actingAs($actor, 'sanctum')->patchJson("{$path}/{$garment->id}", ['title' => '  '])
        ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '衣物标题不能为空。');
    $this->actingAs($actor, 'sanctum')->patchJson("{$path}/{$garment->id}", ['title' => str_repeat('衣', 51)])
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($actor, 'sanctum')->patchJson("{$path}/{$legacy->id}", ['notes' => '旧衣物备注'])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.garment.title', null);

    $this->assertDatabaseHas('garments', ['id' => $garment->id, 'title' => '新标题']);
    $this->assertDatabaseHas('garments', ['id' => $legacy->id, 'title' => null]);
})->with(['customer', 'employee']);

test('a new outfit retains garment titles from creation after a garment is renamed', function (string $actorType) {
    $actor = $actorType === 'customer' ? Customer::factory()->create() : Employee::factory()->create();
    $attributes = ['customer_id' => $actor->id];

    if ($actor instanceof Employee) {
        $store = Store::factory()->create();
        StoreMembership::factory()->create(['employee_id' => $actor->id, 'store_id' => $store->id]);
        $attributes = ['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $actor->id];
    }

    $top = Garment::factory()->create([...$attributes, 'title' => '原上衣', 'image_ref' => 'garments/top.png']);
    $pants = Garment::factory()->create([...$attributes, 'title' => '原裤装', 'category' => 'bottoms', 'image_ref' => 'garments/pants.png']);
    $path = "/api/{$actorType}/outfits";

    $created = $this->actingAs($actor, 'sanctum')->postJson($path, [
        'plan_gender' => 'male',
        'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit.summary', '原上衣、原裤装')
        ->assertJsonPath('data.items.0.item_snapshot.title', '原上衣')
        ->assertJsonPath('data.items.1.item_snapshot.title', '原裤装');

    $top->update(['title' => '新上衣']);

    $this->actingAs($actor, 'sanctum')->getJson($path.'/'.$created->json('data.outfit.id'))
        ->assertOk()->assertJsonPath('data.items.0.item_snapshot.title', '原上衣')
        ->assertJsonPath('data.outfit.summary', '原上衣、原裤装');
    $this->assertDatabaseHas('garments', ['id' => $top->id, 'title' => '新上衣']);
})->with(['customer', 'employee']);
