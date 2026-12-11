<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Support\PrivateImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('customer store products require a prior service claim from that store', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $store = Store::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('product.png'), 'employees', $store->created_by_employee_id, 'garment')['file_ref'];
    $product = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null,
        'source' => 'store_product', 'sale_status' => 'available', 'image_ref' => $imageRef,
    ]);
    $generation = ['source' => 'store_products', 'occasion' => 'work', 'garment_ids' => [$product->id]];
    $tryOnRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('self.png'), 'customers', $customer->id, 'try_on')['file_ref'];
    $preview = '/api/customer/system/files/preview?'.http_build_query(['file_ref' => $imageRef]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $generation)
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'items' => [['garment_id' => $product->id, 'position' => 0]],
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$product->id], 'person_image_ref' => $tryOnRef,
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->get($preview)->assertOk()->assertJsonPath('ret', 404);

    $service = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $link = ServiceClaimLink::factory()->create(['service_id' => $service->id]);
    ServiceClaim::factory()->create([
        'service_id' => $service->id, 'claim_link_id' => $link->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $generation)
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'source' => 'store_products', 'occasion' => 'work',
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'items' => [['garment_id' => $product->id, 'position' => 0]],
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->get($preview)
        ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('customer product list includes only available products from claimed stores', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    $product = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'source' => 'store_product',
        'sale_status' => 'available', 'category' => 'tops', 'color' => 'blue', 'price' => 80,
    ]);
    Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'source' => 'store_product', 'sale_status' => 'unavailable']);
    Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'source' => 'manual']);
    Garment::factory()->create(['store_id' => $otherStore->id, 'customer_id' => null, 'source' => 'store_product', 'sale_status' => 'available']);
    $deleted = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'source' => 'store_product', 'sale_status' => 'available']);
    $deleted->delete();

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')
        ->assertOk()->assertJsonPath('data.total', 0);

    $service = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $link = ServiceClaimLink::factory()->create(['service_id' => $service->id]);
    ServiceClaim::factory()->create(['service_id' => $service->id, 'claim_link_id' => $link->id, 'customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/products?category=tops&color=blue&min_price=70&max_price=90&per_page=1')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $product->id);

    $this->actingAs($otherCustomer, 'sanctum')->getJson('/api/customer/products')
        ->assertOk()->assertJsonPath('data.total', 0);

    $this->actingAs(Employee::factory()->create(), 'sanctum')->getJson('/api/customer/products')
        ->assertOk()->assertJsonPath('ret', 403);
});
