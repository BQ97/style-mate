<?php

use App\Models\Customer;
use App\Models\Garment;
use App\Models\Outfit;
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
