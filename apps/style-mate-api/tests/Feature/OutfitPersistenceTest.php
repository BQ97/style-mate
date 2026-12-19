<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer cannot create an outfit from a pictureless garment', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => null]);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'male',
            'items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('outfits', 0);
});

test('an employee creates an outfit draft with a persistent garment snapshot and saves it idempotently', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id,
        'category' => 'tops', 'color' => 'blue', 'image_ref' => 'private/test-tops.png',
    ]);
    $pants = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id,
        'category' => 'bottoms', 'image_ref' => 'private/test-pants.png',
    ]);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfits', [
            'plan_gender' => 'male',
            'title' => 'Blue outfit',
            'items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit.status', 'draft')
        ->assertJsonPath('data.items.0.item_snapshot.color', 'blue');

    $outfitId = $created->json('data.outfit.id');
    $garment->delete();

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('data.items.0.item_snapshot.color', 'blue');

    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfitId}/save", [])
        ->assertOk()
        ->assertJsonPath('data.outfit_id', $outfitId)
        ->assertJsonPath('data.summary', '')
        ->assertJsonPath('data.status', 'saved');

    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfitId}/save", [])
        ->assertOk()
        ->assertJsonPath('data.status', 'saved');

    $this->assertDatabaseCount('service_records', 1);
    expect(Outfit::query()->find($outfitId)->service_id)->not->toBeNull();
});

test('an employee outfit condition snapshot keeps creation-time option codes beside condition ids', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $top = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id,
        'image_ref' => 'private/test-tops.png',
    ]);
    $pants = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id,
        'category' => 'bottoms', 'image_ref' => 'private/test-pants.png',
    ]);
    $occasionId = taxonomyOptionId('occasion', 'work');
    $seasonIds = [taxonomyOptionId('season', 'summer'), taxonomyOptionId('season', 'spring')];
    $preferredColorIds = [taxonomyOptionId('color', 'blue'), taxonomyOptionId('color', 'red')];
    $excludedColorIds = [taxonomyOptionId('color', 'red')];

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfits', [
            'plan_gender' => 'male',
            'title' => 'Blue outfit',
            'conditions' => [
                'source' => 'store_wardrobe',
                'occasion_id' => $occasionId,
                'season_ids' => $seasonIds,
                'preferred_color_ids' => $preferredColorIds,
                'excluded_color_ids' => $excludedColorIds,
                'garment_ids' => [$top->id, $pants->id],
            ],
            'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $conditions = Outfit::query()->findOrFail($created->json('data.outfit.id'))->conditions;

    expect($conditions)
        ->toMatchArray([
            'source' => 'store_wardrobe',
            'occasion_id' => $occasionId,
            'occasion' => 'work',
            'season_ids' => $seasonIds,
            'seasons' => ['summer', 'spring'],
            'preferred_color_ids' => $preferredColorIds,
            'preferred_colors' => ['blue', 'red'],
            'excluded_color_ids' => $excludedColorIds,
            'excluded_colors' => ['red'],
            'garment_ids' => [$top->id, $pants->id],
        ])
        ->and($created->json('data.outfit.conditions'))->toBe($conditions);
});

test('updating outfit conditions adds creation-time option codes for their ids', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $outfitId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', ['plan_gender' => 'male', 'items' => [
            ['garment_id' => $top->id, 'position' => 0],
            ['garment_id' => $pants->id, 'position' => 1],
        ]])
        ->json('data.outfit.id');
    $occasionId = taxonomyOptionId('occasion', 'work');
    $seasonIds = [taxonomyOptionId('season', 'winter')];

    $updated = $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/outfits/{$outfitId}", [
            'conditions' => ['occasion_id' => $occasionId, 'season_ids' => $seasonIds],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $conditions = Outfit::query()->findOrFail($outfitId)->conditions;

    expect($conditions)
        ->toMatchArray([
            'occasion_id' => $occasionId,
            'occasion' => 'work',
            'season_ids' => $seasonIds,
            'seasons' => ['winter'],
        ])
        ->and($conditions)->not->toHaveKeys(['preferred_colors', 'excluded_colors'])
        ->and($updated->json('data.outfit.conditions'))->toBe($conditions);
});

test('outfit conditions without taxonomy ids are stored unchanged', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $conditions = [
        'generated_reasons' => [['garment_id' => $top->id, 'reason' => '同色系']],
    ];

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'male',
            'conditions' => $conditions,
            'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $outfit = Outfit::query()->findOrFail($created->json('data.outfit.id'));

    expect($outfit->conditions)->toBe($conditions)
        ->and($created->json('data.outfit.conditions'))->toBe($conditions);
});

test('an employee cannot create an outfit from another store garment', function () {
    $employee = Employee::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id]);
    $otherGarment = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory()]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfits', ['plan_gender' => 'male', 'items' => [['garment_id' => $otherGarment->id, 'position' => 0]]])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('outfits', 0);
});

test('an outfit draft rejects duplicate positions and leaves no outfit', function () {
    $customer = Customer::factory()->create();
    $first = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-first.png']);
    $second = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-second.png']);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', ['plan_gender' => 'male', 'items' => [
            ['garment_id' => $first->id, 'position' => 0],
            ['garment_id' => $second->id, 'position' => 0],
        ]])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('outfits', 0);
});

test('an employee outfit remains private to its creator after saving', function () {
    $creator = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $creator->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $creator->id, 'image_ref' => 'private/test-tops.png']);
    $pants = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $creator->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $outfitId = $this->actingAs($creator, 'sanctum')
        ->postJson('/api/employee/outfits', ['plan_gender' => 'male', 'items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]]])
        ->json('data.outfit.id');

    $this->actingAs($colleague, 'sanctum')
        ->getJson("/api/employee/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($creator, 'sanctum')->postJson("/api/employee/outfits/{$outfitId}/save", [])->assertJsonPath('ret', 200);

    $this->actingAs($creator, 'sanctum')
        ->getJson("/api/employee/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($colleague, 'sanctum')
        ->getJson("/api/employee/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($colleague, 'sanctum')
        ->patchJson("/api/employee/outfits/{$outfitId}", ['title' => 'changed'])
        ->assertOk()
        ->assertJsonPath('ret', 404);
});

test('employee outfit list filters own outfits by status', function () {
    $employee = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $colleague->id, 'store_id' => $store->id]);
    $ownDraft = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id, 'status' => 'draft',
    ]);
    $ownSaved = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id, 'status' => 'saved',
    ]);
    Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $colleague->id, 'status' => 'saved',
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfits?status=saved&per_page=20')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $ownSaved->id);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfits?status=draft&per_page=20')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $ownDraft->id);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfits?per_page=20')
        ->assertOk()
        ->assertJsonPath('data.total', 2);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfits?status=invalid&per_page=20')
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('changing draft items invalidates its old mannequin image', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-top.png']);
    $first = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-first.png']);
    $second = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-second.png']);
    $outfitId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', ['plan_gender' => 'male', 'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $first->id, 'position' => 1]]])
        ->json('data.outfit.id');
    Storage::disk('public')->put('old/image.png', 'image');
    Outfit::query()->find($outfitId)->update(['mannequin_image_ref' => 'old/image.png']);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/outfits/{$outfitId}", ['items' => [['garment_id' => $second->id, 'position' => 0], ['garment_id' => $top->id, 'position' => 1]]])
        ->assertOk()
        ->assertJsonPath('data.outfit.mannequin_image_ref', null)
        ->assertJsonPath('data.items.0.garment_id', $second->id);

    Storage::disk('public')->assertMissing('old/image.png');
});

test('changing a draft garment snapshot invalidates its old mannequin image', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'blue', 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $outfitId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', ['plan_gender' => 'male', 'items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]]])
        ->json('data.outfit.id');
    Storage::disk('public')->put('old/image.png', 'image');
    Outfit::query()->find($outfitId)->update(['mannequin_image_ref' => 'old/image.png']);
    $garment->update(['color' => 'red']);

    $this->actingAs($customer, 'sanctum')
        ->patchJson("/api/customer/outfits/{$outfitId}", ['items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]]])
        ->assertOk()
        ->assertJsonPath('data.outfit.mannequin_image_ref', null)
        ->assertJsonPath('data.items.0.item_snapshot.color', 'red');

    Storage::disk('public')->assertMissing('old/image.png');
});
