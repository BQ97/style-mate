<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('custom outfit keeps ordered title snapshots and only recomputes when composition changes', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '白衬衫', 'image_ref' => 'garments/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '黑长裤', 'category' => 'bottoms', 'image_ref' => 'garments/pants.png']);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'title' => '我的方案', 'plan_gender' => 'male',
        'items' => [['garment_id' => $top->id, 'position' => 1], ['garment_id' => $pants->id, 'position' => 0]],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.origin', 'custom')
        ->assertJsonPath('data.outfit.title', '我的方案')->assertJsonPath('data.outfit.summary', '黑长裤、白衬衫')
        ->assertJsonPath('data.items.0.item_snapshot.title', '黑长裤');
    $id = $created->json('data.outfit.id');
    $top->update(['title' => '新衬衫']);

    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/outfits/{$id}", [
        'title' => '新方案', 'description' => '说明',
        'items' => [['garment_id' => $top->id, 'position' => 1], ['garment_id' => $pants->id, 'position' => 0]],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '黑长裤、白衬衫')
        ->assertJsonPath('data.items.1.item_snapshot.title', '白衬衫');

    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/outfits/{$id}", [
        'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '新衬衫、黑长裤');
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$id}/save")
        ->assertJsonPath('data.summary', '新衬衫、黑长裤');
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?status=saved')
        ->assertJsonPath('data.data.0.summary', '新衬衫、黑长裤')
        ->assertJsonPath('data.data.0.origin', 'custom');
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/outfits/{$id}")
        ->assertJsonPath('data.items.0.item_snapshot.title', '新衬衫')
        ->assertJsonPath('data.outfit.summary', '新衬衫、黑长裤');
});

test('legacy and generated outfits retain their existing summaries on update', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '上衣', 'image_ref' => 'garments/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '裤子', 'category' => 'bottoms', 'image_ref' => 'garments/pants.png']);

    foreach ([null, 'ai_wardrobe', 'ai_selected'] as $origin) {
        $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'origin' => $origin, 'summary' => 'Agent 摘要', 'status' => 'draft', 'plan_gender' => 'male']);
        $outfit->items()->createMany([
            ['garment_id' => $top->id, 'position' => 0, 'item_snapshot' => ['id' => $top->id, 'category' => 'tops', 'gender' => 'male', 'top_role' => 'base', 'title' => '上衣']],
            ['garment_id' => $pants->id, 'position' => 1, 'item_snapshot' => ['id' => $pants->id, 'category' => 'bottoms', 'subcategory' => 'pants', 'gender' => 'male', 'title' => '裤子']],
        ]);
        $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/outfits/{$outfit->id}", [
            'items' => [['garment_id' => $pants->id, 'position' => 0], ['garment_id' => $top->id, 'position' => 1]],
        ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', 'Agent 摘要');
    }
});

test('employee custom outfit persists summary across draft updates, save, list and detail', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $attributes = ['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id];
    $top = Garment::factory()->create([...$attributes, 'title' => '门店上衣', 'image_ref' => 'garments/top.png']);
    $pants = Garment::factory()->create([...$attributes, 'title' => '门店长裤', 'category' => 'bottoms', 'image_ref' => 'garments/pants.png']);
    $id = $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfits', [
        'plan_gender' => 'male', 'title' => '员工自选',
        'items' => [['garment_id' => $top->id, 'position' => 1], ['garment_id' => $pants->id, 'position' => 0]],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.origin', 'custom')
        ->assertJsonPath('data.outfit.summary', '门店长裤、门店上衣')->json('data.outfit.id');

    $top->update(['title' => '已改名上衣']);
    $this->actingAs($employee, 'sanctum')->patchJson("/api/employee/outfits/{$id}", [
        'title' => '修改标题', 'description' => '修改说明',
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '门店长裤、门店上衣')
        ->assertJsonPath('data.items.1.item_snapshot.title', '门店上衣');
    $this->actingAs($employee, 'sanctum')->patchJson("/api/employee/outfits/{$id}", [
        'items' => [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '已改名上衣、门店长裤');
    $this->actingAs($employee, 'sanctum')->postJson("/api/employee/outfits/{$id}/save", [])
        ->assertJsonPath('ret', 200)->assertJsonPath('data.summary', '已改名上衣、门店长裤');
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/outfits?status=saved')
        ->assertJsonPath('data.data.0.summary', '已改名上衣、门店长裤');
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/outfits/{$id}")
        ->assertJsonPath('data.outfit.summary', '已改名上衣、门店长裤')
        ->assertJsonPath('data.items.0.item_snapshot.title', '已改名上衣');
});

test('four piece custom composition uses position order and rejects a fifth garment', function () {
    $customer = Customer::factory()->create(['gender' => 'female']);
    $pieces = [
        Garment::factory()->create(['customer_id' => $customer->id, 'title' => '内搭', 'category' => 'tops', 'gender' => 'female', 'top_role' => 'inner', 'image_ref' => 'garments/inner.png']),
        Garment::factory()->create(['customer_id' => $customer->id, 'title' => '外套', 'category' => 'outerwear', 'gender' => 'female', 'top_role' => 'outer', 'image_ref' => 'garments/outer.png']),
        Garment::factory()->create(['customer_id' => $customer->id, 'title' => '半裙', 'category' => 'bottoms', 'subcategory' => 'skirt', 'gender' => 'female', 'image_ref' => 'garments/skirt.png']),
        Garment::factory()->create(['customer_id' => $customer->id, 'title' => '丝袜', 'category' => 'accessories', 'subcategory' => 'stockings', 'gender' => 'female', 'image_ref' => 'garments/stockings.png']),
    ];
    $items = array_map(fn (int $index): array => ['garment_id' => $pieces[$index]->id, 'position' => 3 - $index], [0, 1, 2, 3]);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'female', 'items' => $items,
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '丝袜、半裙、外套、内搭')
        ->assertJsonPath('data.items.0.item_snapshot.title', '丝袜')
        ->assertJsonPath('data.items.3.item_snapshot.title', '内搭');

    $fifth = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '鞋子', 'category' => 'shoes', 'gender' => 'female', 'image_ref' => 'garments/shoes.png']);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'female', 'items' => [...$items, ['garment_id' => $fifth->id, 'position' => 4]],
    ])->assertJsonPath('ret', 422);
});

test('unchanged AI items preserve reason and mannequin and numeric string positions do not change composition', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '上衣', 'image_ref' => 'garments/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '裤子', 'category' => 'bottoms', 'image_ref' => 'garments/pants.png']);
    $items = [['garment_id' => $top->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]];
    $customId = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'male', 'items' => $items,
    ])->json('data.outfit.id');
    Outfit::query()->findOrFail($customId)->update(['mannequin_image_ref' => 'renders/custom.png']);
    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/outfits/{$customId}", [
        'items' => [['garment_id' => $top->id, 'position' => '0'], ['garment_id' => $pants->id, 'position' => '1']],
    ])->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', '上衣、裤子')
        ->assertJsonPath('data.outfit.mannequin_image_ref', 'renders/custom.png');

    $ai = Outfit::factory()->create(['customer_id' => $customer->id, 'origin' => 'ai_selected', 'summary' => 'Agent 摘要', 'status' => 'draft', 'plan_gender' => 'male', 'mannequin_image_ref' => 'renders/ai.png']);
    $snapshots = Outfit::query()->findOrFail($customId)->items()->get();
    foreach ($snapshots as $snapshot) {
        $ai->items()->create(['garment_id' => $snapshot->garment_id, 'position' => $snapshot->position, 'item_snapshot' => [...$snapshot->item_snapshot, 'reason' => 'Agent 理由']]);
    }
    $originalItemIds = $ai->items()->pluck('id')->all();
    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/outfits/{$ai->id}", ['items' => $items])
        ->assertJsonPath('ret', 200)->assertJsonPath('data.outfit.summary', 'Agent 摘要')
        ->assertJsonPath('data.outfit.mannequin_image_ref', 'renders/ai.png')
        ->assertJsonPath('data.items.0.item_snapshot.reason', 'Agent 理由');
    expect($ai->items()->pluck('id')->all())->toBe($originalItemIds);
});
