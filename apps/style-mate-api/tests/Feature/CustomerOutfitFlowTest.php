<?php

use App\Models\Customer;
use App\Models\Garment;
use App\Models\Outfit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('a customer saves their selected draft before mannequin rendering and can remove it from history', function () {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $outfitId = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'male',
        'items' => [['garment_id' => $garment->id, 'position' => 0], ['garment_id' => $pants->id, 'position' => 1]],
    ])->assertOk()->assertJsonPath('data.outfit.status', 'draft')->json('data.outfit.id');

    $this->actingAs($other, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('data.outfit_id', $outfitId)
        ->assertJsonPath('data.summary', '')
        ->assertJsonPath('data.status', 'saved');
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('data.outfit_id', $outfitId)
        ->assertJsonPath('data.summary', '')
        ->assertJsonPath('data.status', 'saved');
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?status=saved')
        ->assertOk()->assertJsonPath('data.total', 1);
    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/outfits/{$outfitId}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    expect(Outfit::withTrashed()->findOrFail($outfitId)->trashed())->toBeTrue();
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/outfits/{$outfitId}")
        ->assertOk()->assertJsonPath('ret', 404);
});

test('a customer can idempotently favorite and filter their saved outfits', function () {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $saved = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
        'status' => 'saved',
    ]);
    $otherSaved = Outfit::factory()->create([
        'customer_id' => $other->id,
        'created_by_customer_id' => $other->id,
        'status' => 'saved',
    ]);
    $draft = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);

    $this->postJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs($other, 'sanctum')->postJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('ret', 404);
    $first = $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('data.outfit_id', $saved->id)
        ->assertJsonPath('data.favorited', true)->json('data.favorited_at');
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('data.favorited_at', $first);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?favorited=true&status=saved')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.favorited', true)
        ->assertJsonPath('data.data.0.id', $saved->id);
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/outfits/{$saved->id}")
        ->assertOk()->assertJsonPath('data.outfit.favorited', true);
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$draft->id}/favorites")
        ->assertOk()->assertJsonPath('ret', 422);

    $this->actingAs($other, 'sanctum')->deleteJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('data.favorited', false)
        ->assertJsonPath('data.favorited_at', null);
    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->assertJsonPath('data.favorited', false);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?favorited=false&status=saved')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $saved->id);

    $this->travel(1)->seconds();
    $second = $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$saved->id}/favorites")
        ->assertOk()->json('data.favorited_at');
    expect($second)->not->toBe($first);

    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/outfits/{$saved->id}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    expect(Outfit::withTrashed()->findOrFail($saved->id)->favorited_at)->toBeNull();
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?favorited=true')
        ->assertOk()->assertJsonPath('data.total', 0);

    expect($otherSaved->fresh()->favorited_at)->toBeNull();
});
