<?php

use App\Ai\Agents\OutfitPlanAgent;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Support\OutfitComposition;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Prompts\AgentPrompt;

uses(LazilyRefreshDatabase::class);

/**
 * @return list<string>
 */
function compositionPlanKeys(string|AgentPrompt $prompt): array
{
    $text = $prompt instanceof AgentPrompt
        ? $prompt->agent->instructions().$prompt->prompt
        : $prompt;
    preg_match_all('/candidate_[a-f0-9-]{36}/', $text, $matches);

    return array_values(array_unique($matches[0]));
}

/**
 * @param  list<int>  $indices
 */
function fakeOutfitSelection(array $indices): void
{
    OutfitPlanAgent::fake(function (string $prompt) use ($indices): array {
        $keys = compositionPlanKeys($prompt);
        $items = [];

        foreach ($indices as $position => $index) {
            $items[] = [
                'candidate_key' => $keys[$index],
                'position' => $position + 1,
                'reason' => '适合当前方案',
            ];
        }

        return ['items' => $items, 'description' => '合规搭配方案', 'summary' => '合规搭配'];
    });
}

function fakeAllOutfitCandidates(): void
{
    OutfitPlanAgent::fake(function (string $prompt): array {
        $keys = compositionPlanKeys($prompt);

        return [
            'items' => collect($keys)->values()->map(fn (string $key, int $index): array => [
                'candidate_key' => $key,
                'position' => $index + 1,
                'reason' => '适合当前方案',
            ])->all(),
            'description' => '合规搭配方案',
            'summary' => '合规搭配',
        ];
    });
}

test('a male base top and pants plan succeeds and records the plan type', function () {
    $customer = Customer::factory()->create(['gender' => 'male']);
    $top = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'male',
        'top_role' => 'base', 'image_ref' => 'private/plan-top.png',
    ]);
    $pants = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/plan-pants.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.plan_gender', 'male')
        ->assertJsonCount(2, 'data.result.items')
        ->assertJsonPath('data.result.items.0.garment_id', $top->id)
        ->assertJsonPath('data.result.items.1.garment_id', $pants->id);

    expect($customer->fresh()->gender)->toBe('male');
});

test('a customer can request a female plan from a male profile and male-only garments are excluded', function () {
    $customer = Customer::factory()->create(['gender' => 'male']);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'male',
        'top_role' => 'base', 'image_ref' => 'private/male-top.png',
    ]);
    $femaleTop = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'female',
        'top_role' => 'base', 'image_ref' => 'private/female-top.png',
    ]);
    $pants = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/unisex-pants.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.plan_gender', 'female')
        ->assertJsonPath('data.result.items.0.garment_id', $femaleTop->id)
        ->assertJsonPath('data.result.items.1.garment_id', $pants->id);

    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => count(compositionPlanKeys($prompt)) === 2
        && str_contains($prompt->agent->instructions(), '女装'));
});

test('a female plan accepts a dress alone', function () {
    $customer = Customer::factory()->create();
    $dress = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'dresses', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/dress.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonCount(1, 'data.result.items')
        ->assertJsonPath('data.result.items.0.garment_id', $dress->id);
});

test('a female plan accepts a dress with stockings', function () {
    $customer = Customer::factory()->create();
    $dress = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'dresses', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/dress.png',
    ]);
    $stockings = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'accessories', 'subcategory' => 'stockings',
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/stockings.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonCount(2, 'data.result.items')
        ->assertJsonPath('data.result.items.0.garment_id', $dress->id)
        ->assertJsonPath('data.result.items.1.garment_id', $stockings->id);
});

test('a female plan rejects a dress paired with ordinary socks or mismatched stockings', function (string $category, string $subcategory) {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'dresses', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/dress.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => $category, 'subcategory' => $subcategory,
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/accessory.png',
    ]);
    fakeOutfitSelection([0, 1]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_combination')
        ->assertJsonPath('data.result', null);
})->with([
    'ordinary socks' => ['accessories', 'sock'],
    'Chinese socks' => ['accessories', '短袜'],
    'ordinary long socks' => ['accessories', '普通长筒袜'],
    'stockings in wrong category' => ['tops', 'stockings'],
]);

test('a female inner top, outer and pants plan succeeds', function () {
    $customer = Customer::factory()->create();
    $inner = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'female',
        'top_role' => 'inner', 'image_ref' => 'private/inner.png',
    ]);
    $outer = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'outerwear', 'gender' => 'female',
        'top_role' => 'outer', 'image_ref' => 'private/outer.png',
    ]);
    $pants = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonCount(3, 'data.result.items')
        ->assertJsonPath('data.result.items.0.garment_id', $inner->id)
        ->assertJsonPath('data.result.items.1.garment_id', $outer->id)
        ->assertJsonPath('data.result.items.2.garment_id', $pants->id);
});

test('every legal top and bottom combination is accepted', function (array $items, string $planGender) {
    $items = array_map(fn (array $item): array => ['gender' => 'unisex', ...$item], $items);

    expect(OutfitComposition::isValid($items, $planGender))->toBeTrue();
})->with([
    'male base top' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'male inner top alone' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'male both top alone' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'male inner and outer' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'female base top and pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'female'],
    'female inner top alone and pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'female'],
    'female both top alone and pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'female'],
    'female inner and outer and pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'pants']], 'female'],
    'female base top and skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '半身裙']], 'female'],
    'female inner top alone and skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'female both top alone and skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'female inner and outer and skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'female base top skirt and stockings' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 3, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'female inner top alone skirt and stockings' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 3, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'female both top alone skirt and stockings' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 3, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'female inner and outer skirt and stockings' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 4, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'male outerwear both top alone' => [[['id' => 1, 'category' => 'outerwear', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'female outerwear both top alone and skirt' => [[['id' => 1, 'category' => 'outerwear', 'top_role' => 'both'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'female outerwear both as inner with outer and skirt' => [[['id' => 1, 'category' => 'outerwear', 'top_role' => 'both'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'female skirt with bottoms tights' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => '裤袜']], 'female'],
    'female base top and shorts' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'shorts']], 'female'],
    'female base top and short pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'short pants']], 'female'],
    'female dress alone' => [[['id' => 1, 'category' => 'dresses']], 'female'],
    'female dress with stockings' => [[['id' => 1, 'category' => 'dresses'], ['id' => 2, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'female base top and Chinese pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '裤装']], 'female'],
    'female base top skirt and Chinese stockings' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '半身裙'], ['id' => 3, 'category' => 'accessories', 'subcategory' => '丝袜']], 'female'],
    'female base top skirt and Chinese tights' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '半身裙'], ['id' => 3, 'category' => 'accessories', 'subcategory' => '连裤袜']], 'female'],
    'female dress with thigh-high stockings' => [[['id' => 1, 'category' => 'dresses'], ['id' => 2, 'category' => 'accessories', 'subcategory' => '长筒袜']], 'female'],
]);

test('employee store outfits accept unset garment attributes with safe defaults', function (array $items, string $planGender) {
    expect(OutfitComposition::isValid($items, $planGender, true))->toBeTrue()
        ->and(OutfitComposition::hasFormableCombination($items, $planGender, true))->toBeTrue()
        ->and(OutfitComposition::isValid($items, $planGender))->toBeFalse();
})->with([
    'male top and bottom without gender, subcategory and top role' => [[['id' => 1, 'category' => 'tops', 'top_role' => null, 'gender' => null], ['id' => 2, 'category' => 'bottoms', 'subcategory' => null, 'gender' => null]], 'male'],
    'female top and bottom without gender, subcategory and top role' => [[['id' => 1, 'category' => 'tops', 'top_role' => null, 'gender' => null], ['id' => 2, 'category' => 'bottoms', 'subcategory' => null, 'gender' => null]], 'female'],
]);

test('employee store outfits still reject explicit gender mismatch and unknown bottom type', function () {
    $genderMismatch = [
        ['id' => 1, 'category' => 'tops', 'top_role' => 'base', 'gender' => 'female'],
        ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants', 'gender' => 'unisex'],
    ];
    $unknownBottom = [
        ['id' => 1, 'category' => 'tops', 'top_role' => 'base', 'gender' => 'unisex'],
        ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'bottoms_custom', 'gender' => 'unisex'],
    ];

    expect(OutfitComposition::isValid($genderMismatch, 'male', true))->toBeFalse()
        ->and(OutfitComposition::hasFormableCombination($genderMismatch, 'male', true))->toBeFalse()
        ->and(OutfitComposition::isValid($unknownBottom, 'male', true))->toBeFalse()
        ->and(OutfitComposition::hasFormableCombination($unknownBottom, 'male', true))->toBeFalse();
});

test('invalid combinations are rejected by the composition rules', function (array $items, string $planGender) {
    $items = array_map(fn (array $item): array => ['gender' => 'unisex', ...$item], $items);

    expect(OutfitComposition::isValid($items, $planGender))->toBeFalse();
})->with([
    'outer alone' => [[['id' => 1, 'category' => 'outerwear', 'top_role' => 'outer']], 'male'],
    'two outers with pants' => [[['id' => 1, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'base used as inner layer' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'two base tops with pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'tops', 'top_role' => 'base'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'skirt alone' => [[['id' => 1, 'category' => 'bottoms', 'subcategory' => 'skirt']], 'female'],
    'skirt with stockings but no top' => [[['id' => 1, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 2, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'skirt with stockings on male plan' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 3, 'category' => 'accessories', 'subcategory' => 'stockings']], 'male'],
    'stockings alone' => [[['id' => 1, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'stockings with pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants'], ['id' => 3, 'category' => 'accessories', 'subcategory' => 'stockings']], 'female'],
    'bottoms tights alone with top' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '裤袜']], 'female'],
    'bottoms short socks is not pants' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'short socks']], 'female'],
    'bottoms dress is not a skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '连衣裙']], 'female'],
    'bottoms one piece dress is not a skirt' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '连身裙']], 'female'],
    'dress with ordinary long socks' => [[['id' => 1, 'category' => 'dresses'], ['id' => 2, 'category' => 'accessories', 'subcategory' => '普通长筒袜']], 'female'],
    'bottoms ordinary long socks with top' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => '普通长筒袜']], 'female'],
    'dress with pants' => [[['id' => 1, 'category' => 'dresses'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants']], 'female'],
    'male dress' => [[['id' => 1, 'category' => 'dresses']], 'male'],
    'duplicate garment' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 1, 'category' => 'bottoms', 'subcategory' => 'pants']], 'male'],
    'more than four pieces' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'inner'], ['id' => 2, 'category' => 'outerwear', 'top_role' => 'outer'], ['id' => 3, 'category' => 'bottoms', 'subcategory' => 'skirt'], ['id' => 4, 'category' => 'accessories', 'subcategory' => 'stockings'], ['id' => 5, 'category' => 'shoes']], 'female'],
    'gender mismatch' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base', 'gender' => 'female'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'pants', 'gender' => 'unisex']], 'male'],
    'unknown bottom' => [[['id' => 1, 'category' => 'tops', 'top_role' => 'base'], ['id' => 2, 'category' => 'bottoms', 'subcategory' => 'bottoms_custom']], 'male'],
]);

test('a female four piece plan and draft are accepted', function () {
    $customer = Customer::factory()->create(['gender' => 'female']);
    $inner = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'female',
        'top_role' => 'inner', 'image_ref' => 'private/inner.png',
    ]);
    $outer = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'outerwear', 'gender' => 'female',
        'top_role' => 'outer', 'image_ref' => 'private/outer.png',
    ]);
    $skirt = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'subcategory' => 'skirt',
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/skirt.png',
    ]);
    $stockings = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'accessories', 'subcategory' => 'stockings',
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/stockings.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonCount(4, 'data.result.items')
        ->assertJsonPath('data.result.items.0.garment_id', $inner->id)
        ->assertJsonPath('data.result.items.1.garment_id', $outer->id)
        ->assertJsonPath('data.result.items.2.garment_id', $skirt->id)
        ->assertJsonPath('data.result.items.3.garment_id', $stockings->id);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'female',
            'description' => '四件套通勤方案',
            'items' => [
                ['garment_id' => $inner->id, 'position' => 0],
                ['garment_id' => $outer->id, 'position' => 1],
                ['garment_id' => $skirt->id, 'position' => 2],
                ['garment_id' => $stockings->id, 'position' => 3],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit.plan_gender', 'female');
});

test('a cardigan or hoodie confirmed as a base top may be worn alone', function (string $subcategory) {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'subcategory' => $subcategory,
        'gender' => 'male', 'top_role' => 'base', 'image_ref' => 'private/top.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'male',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeAllOutfitCandidates();

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonCount(2, 'data.result.items');
})->with(['cardigan', 'hoodie']);

test('an outfit plan refuses a candidate set without a valid combination', function (array $garments, string $planGender) {
    Queue::fake();
    $customer = Customer::factory()->create();

    foreach ($garments as $attributes) {
        Garment::factory()->create([
            'customer_id' => $customer->id,
            'category' => $attributes['category'] ?? 'tops',
            'subcategory' => $attributes['subcategory'] ?? null,
            'gender' => $attributes['gender'] ?? 'unisex',
            'top_role' => array_key_exists('top_role', $attributes) ? $attributes['top_role'] : 'base',
            'image_ref' => 'private/plan-'.uniqid().'.png',
        ]);
    }

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => $planGender, 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '当前可选衣物无法组成合法搭配，请补充上衣、裤装、半身裙或女装连衣裙。');

    Queue::assertNothingPushed();
})->with([
    'top only' => [[['category' => 'tops', 'top_role' => 'base']], 'male'],
    'pants only' => [[['category' => 'bottoms', 'top_role' => null]], 'male'],
    'skirt is not pants' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'skirt', 'top_role' => null]], 'male'],
    'pants without subcategory are unknown' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => null, 'top_role' => null]], 'male'],
    'pants with unknown subcategory' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'bottoms_custom', 'top_role' => null]], 'male'],
    'half skirt is not pants' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'skirt', 'top_role' => null]], 'male'],
    'short socks are not pants' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'short socks', 'top_role' => null]], 'female'],
    'dress under bottoms is not a skirt' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => '连衣裙', 'top_role' => null]], 'female'],
    'one piece dress under bottoms is not a skirt' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => '连身裙', 'top_role' => null]], 'female'],
    'male dress' => [[['category' => 'dresses', 'gender' => 'unisex', 'top_role' => null]], 'male'],
    'gender mismatch' => [[['category' => 'tops', 'gender' => 'female', 'top_role' => 'base'], ['category' => 'bottoms', 'gender' => 'unisex', 'top_role' => null]], 'male'],
]);

test('an outfit plan rejects a model result with outerwear instead of a base top', function () {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'unisex',
        'top_role' => 'base', 'image_ref' => 'private/base.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'outerwear', 'gender' => 'unisex',
        'top_role' => 'outer', 'image_ref' => 'private/outer.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeOutfitSelection([1, 2]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_combination')
        ->assertJsonPath('data.result', null);
});

test('an outfit plan rejects two outers with pants', function () {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'unisex',
        'top_role' => 'base', 'image_ref' => 'private/base.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'outerwear', 'gender' => 'unisex',
        'top_role' => 'outer', 'image_ref' => 'private/outer-one.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'outerwear', 'gender' => 'unisex',
        'top_role' => 'outer', 'image_ref' => 'private/outer-two.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeOutfitSelection([1, 2, 3]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_combination')
        ->assertJsonPath('data.result', null);
});

test('an outfit plan rejects a model result with an unconfirmed bottom type', function (string $subcategory) {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'female',
        'top_role' => 'base', 'image_ref' => 'private/base.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'subcategory' => $subcategory,
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/unknown-bottom.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'subcategory' => 'pants',
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeOutfitSelection([0, 1]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_combination')
        ->assertJsonPath('data.result', null);
})->with(['short socks', '连衣裙', '连身裙']);

test('an outfit plan rejects a female dress paired with pants', function () {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'dresses', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/dress.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    fakeOutfitSelection([0, 1]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'female', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_combination')
        ->assertJsonPath('data.result', null);
});

test('an outfit plan rejects repeated garments in the model result', function () {
    $customer = Customer::factory()->create();
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'unisex',
        'top_role' => 'base', 'image_ref' => 'private/base.png',
    ]);
    Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);
    OutfitPlanAgent::fake(function (string $prompt): array {
        $keys = compositionPlanKeys($prompt);

        return [
            'items' => [
                ['candidate_key' => $keys[0], 'position' => 1, 'reason' => '上衣'],
                ['candidate_key' => $keys[0], 'position' => 2, 'reason' => '重复'],
            ],
            'description' => '重复衣物',
            'summary' => '重复搭配',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_model_output')
        ->assertJsonPath('data.result', null);
});

test('a customer outfit draft stores the plan type and garment attributes', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'female',
        'top_role' => 'base', 'image_ref' => 'private/top.png',
    ]);
    $pants = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'unisex',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'female',
            'items' => [
                ['garment_id' => $top->id, 'position' => 0],
                ['garment_id' => $pants->id, 'position' => 1],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit.plan_gender', 'female')
        ->assertJsonPath('data.items.0.item_snapshot.gender', 'female')
        ->assertJsonPath('data.items.0.item_snapshot.top_role', 'base');
});

test('a customer outfit draft accepts a female dress with stockings', function () {
    $customer = Customer::factory()->create();
    $dress = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'dresses', 'gender' => 'female',
        'top_role' => null, 'image_ref' => 'private/dress.png',
    ]);
    $stockings = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'accessories', 'subcategory' => 'stockings',
        'gender' => 'female', 'top_role' => null, 'image_ref' => 'private/stockings.png',
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'female',
            'items' => [
                ['garment_id' => $dress->id, 'position' => 0],
                ['garment_id' => $stockings->id, 'position' => 1],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit.plan_gender', 'female');
});

test('outfit creation rejects invalid garment combinations', function (array $garments, string $planGender) {
    $customer = Customer::factory()->create();
    $items = [];

    foreach ($garments as $index => $attributes) {
        $garment = Garment::factory()->create([
            'customer_id' => $customer->id,
            'category' => $attributes['category'] ?? 'tops',
            'subcategory' => $attributes['subcategory'] ?? null,
            'gender' => $attributes['gender'] ?? 'unisex',
            'top_role' => array_key_exists('top_role', $attributes) ? $attributes['top_role'] : 'base',
            'image_ref' => 'private/outfit-'.uniqid().'.png',
        ]);
        $items[] = ['garment_id' => $garment->id, 'position' => $index];
    }

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', ['plan_gender' => $planGender, 'items' => $items])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '方案组合不符合要求，请按男装或女装方案规则选择衣物。');

    $this->assertDatabaseCount('outfits', 0);
})->with([
    'top only' => [[['category' => 'tops', 'top_role' => 'base']], 'male'],
    'pants only' => [[['category' => 'bottoms', 'top_role' => null]], 'male'],
    'outer as top' => [[['category' => 'outerwear', 'top_role' => 'outer'], ['category' => 'bottoms', 'top_role' => null]], 'male'],
    'two outers with pants' => [[['category' => 'outerwear', 'top_role' => 'outer'], ['category' => 'outerwear', 'top_role' => 'outer'], ['category' => 'bottoms', 'top_role' => null]], 'male'],
    'pants without subcategory are unknown' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => null, 'top_role' => null]], 'male'],
    'pants with unknown subcategory' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'bottoms_custom', 'top_role' => null]], 'male'],
    'half skirt is not pants' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'skirt', 'top_role' => null]], 'male'],
    'short socks are not pants' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => 'short socks', 'top_role' => null]], 'female'],
    'dress under bottoms is not a skirt' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => '连衣裙', 'top_role' => null]], 'female'],
    'one piece dress under bottoms is not a skirt' => [[['category' => 'tops', 'top_role' => 'base'], ['category' => 'bottoms', 'subcategory' => '连身裙', 'top_role' => null]], 'female'],
    'male dress' => [[['category' => 'dresses', 'gender' => 'unisex', 'top_role' => null]], 'male'],
    'gender mismatch' => [[['category' => 'tops', 'gender' => 'female', 'top_role' => 'base'], ['category' => 'bottoms', 'gender' => 'unisex', 'top_role' => null]], 'male'],
]);

test('changing the plan type rejects an existing combination that no longer matches', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'male',
        'top_role' => 'base', 'image_ref' => 'private/top.png',
    ]);
    $pants = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'bottoms', 'gender' => 'male',
        'top_role' => null, 'image_ref' => 'private/pants.png',
    ]);

    $outfitId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits', [
            'plan_gender' => 'male',
            'items' => [
                ['garment_id' => $top->id, 'position' => 0],
                ['garment_id' => $pants->id, 'position' => 1],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->json('data.outfit.id');

    $this->actingAs($customer, 'sanctum')
        ->patchJson('/api/customer/outfits/'.$outfitId, ['plan_gender' => 'female'])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    expect(Outfit::query()->findOrFail($outfitId)->plan_gender)->toBe('male');
});

test('an invalid legacy draft cannot be saved', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create([
        'customer_id' => $customer->id, 'category' => 'tops', 'gender' => 'male',
        'top_role' => 'base', 'image_ref' => 'private/top.png',
    ]);
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id, 'created_by_customer_id' => $customer->id,
        'status' => 'draft', 'plan_gender' => 'male',
    ]);
    $outfit->items()->create([
        'garment_id' => $top->id,
        'position' => 0,
        'item_snapshot' => outfitTopSnapshot('private/top.png', ['gender' => 'male']),
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfits/'.$outfit->id.'/save')
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '方案组合不符合要求，请重新选择衣物。');

    expect($outfit->fresh()->status)->toBe('draft');
});

test('an outfit plan requires an explicit plan type', function () {
    Queue::fake();
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('ai_tasks', 0);
});

test('an employee outfit plan requires an explicit plan type', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('ai_tasks', 0);
});
