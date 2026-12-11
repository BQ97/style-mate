<?php

use App\Models\Customer;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Support\PrivateImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('accepts an outfit as the only try-on source', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $personRef = $images->store(UploadedFile::fake()->image('person.png'), 'customers', $customer->id, 'try_on')['file_ref'];
    $garmentRef = $images->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $garmentRef]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'person_image_ref' => $personRef,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending');
});

test('rejects missing, conflicting and duplicate try-on sources', function () {
    $customer = Customer::factory()->create();
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', ['person_image_ref' => 'customers/1/person/portrait.png'])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'garment_ids' => [$garment->id],
            'person_image_ref' => 'customers/1/person/portrait.png',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id, $garment->id],
            'person_image_ref' => 'customers/1/person/portrait.png',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});
