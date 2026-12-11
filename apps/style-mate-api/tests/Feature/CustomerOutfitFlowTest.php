<?php

use App\Models\Customer;
use App\Models\Garment;
use App\Models\Outfit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('a customer saves their selected draft before mannequin rendering and can remove it from history', function () {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);
    $outfitId = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'items' => [['garment_id' => $garment->id, 'position' => 0]],
    ])->assertOk()->assertJsonPath('data.outfit.status', 'draft')->json('data.outfit.id');

    $this->actingAs($other, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('data.status', 'saved');
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfitId}/save")
        ->assertOk()->assertJsonPath('data.status', 'saved');
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits?status=saved')
        ->assertOk()->assertJsonPath('data.total', 1);
    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/outfits/{$outfitId}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    expect(Outfit::withTrashed()->findOrFail($outfitId)->trashed())->toBeTrue();
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/outfits/{$outfitId}")
        ->assertOk()->assertJsonPath('ret', 404);
});
