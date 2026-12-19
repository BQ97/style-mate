<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\ServiceClaim;
use App\Models\ServiceClaimLink;
use App\Models\ServiceRecord;
use App\Models\Store;
use App\Models\Subject;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('customer store products require a prior service claim from that store', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $store = Store::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('product.png'));
    $product = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null,
        'source' => 'store_product', 'sale_status' => 'available', 'image_ref' => $imageRef,
    ]);
    $pantsProduct = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'category' => 'bottoms', 'title' => '门店长裤',
        'source' => 'store_product', 'sale_status' => 'available', 'image_ref' => $imageRef,
    ]);
    $generation = ['plan_gender' => 'male', 'source' => 'store_products', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$product->id, $pantsProduct->id]];
    $tryOnRef = storeTestImage(UploadedFile::fake()->image('self.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $tryOnRef,
        'status' => 'succeeded',
    ]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $generation)
        ->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'male',
        'items' => [['garment_id' => $product->id, 'position' => 0], ['garment_id' => $pantsProduct->id, 'position' => 1]],
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$product->id], 'subject_id' => $subject->id,
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')->assertOk()->assertJsonPath('data.total', 0);

    $service = ServiceRecord::factory()->create(['store_id' => $store->id]);
    $link = ServiceClaimLink::factory()->create(['service_id' => $service->id]);
    ServiceClaim::factory()->create([
        'service_id' => $service->id, 'claim_link_id' => $link->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $generation)
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'store_products', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfits', [
        'plan_gender' => 'male',
        'items' => [['garment_id' => $product->id, 'position' => 0], ['garment_id' => $pantsProduct->id, 'position' => 1]],
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/products')
        ->assertOk()->assertJsonPath('data.data.0.image_ref', $imageRef)
        ->assertJsonPath('data.data.0.title', '门店长裤');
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
