<?php

use App\Models\Customer;
use App\Models\Garment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('deleting garments preserves a shared image until its final reference is removed', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = 'wardrobe/shared-shirt.png';
    Storage::disk('public')->put($imageRef, 'image');
    $first = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);
    $second = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);

    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/wardrobe/items/{$first->id}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    Storage::disk('public')->assertExists($imageRef);

    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/wardrobe/items/{$second->id}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    Storage::disk('public')->assertMissing($imageRef);
});

test('replacing a garment image retains a shared old image until its final reference is removed', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $oldImageRef = 'wardrobe/old-shirt.png';
    $newImageRef = 'wardrobe/new-shirt.png';
    $anotherImageRef = 'wardrobe/another-shirt.png';
    Storage::disk('public')->put($oldImageRef, 'old');
    Storage::disk('public')->put($newImageRef, 'new');
    Storage::disk('public')->put($anotherImageRef, 'another');
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $oldImageRef]);
    $otherGarment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $oldImageRef]);

    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/wardrobe/items/{$garment->id}", [
        'image_ref' => $newImageRef,
    ])->assertOk()->assertJsonPath('data.garment.image_ref', $newImageRef);
    Storage::disk('public')->assertExists([$oldImageRef, $newImageRef]);

    $this->actingAs($customer, 'sanctum')->patchJson("/api/customer/wardrobe/items/{$otherGarment->id}", [
        'image_ref' => $anotherImageRef,
    ])->assertOk()->assertJsonPath('data.garment.image_ref', $anotherImageRef);
    Storage::disk('public')->assertMissing($oldImageRef);
    Storage::disk('public')->assertExists([$newImageRef, $anotherImageRef]);
});
