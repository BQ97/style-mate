<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Support\PrivateImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer previews only their own uploaded image', function () {
    Storage::fake('local');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $ref = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('person.png'), 'customers', $owner->id, 'try_on')['file_ref'];
    $path = '/api/customer/system/files/preview?'.http_build_query(['file_ref' => $ref]);

    $this->get($path)->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs($other, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->get($path)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($owner, 'sanctum')->get('/api/customer/system/files/preview?file_ref=../.env')
        ->assertOk()->assertJsonPath('ret', 404);
});

test('store garment previews are shared within one store but never with another store', function () {
    Storage::fake('local');
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    $owner = Employee::factory()->create();
    $teammate = Employee::factory()->create();
    $outsider = Employee::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $owner->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $teammate->id]);
    StoreMembership::factory()->create(['store_id' => $otherStore->id, 'employee_id' => $outsider->id]);
    $ref = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'employees', $owner->id, 'garment')['file_ref'];
    Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'image_ref' => $ref]);
    $path = '/api/employee/system/files/preview?'.http_build_query(['file_ref' => $ref]);

    $this->actingAs($teammate, 'sanctum')->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs($outsider, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
    $owner->memberships()->where('store_id', $store->id)->update(['status' => 'removed']);
    $this->actingAs($owner, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
});

test('generated try-on images are readable only by the task creator and mannequin images follow outfit visibility', function () {
    Storage::fake('local');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $tryOnRef = 'generated/try_on/1/12345678-1234-1234-1234-123456789abc.png';
    $mannequinRef = 'generated/mannequin/2/12345678-1234-1234-1234-123456789abc.png';
    Storage::disk('local')->put($tryOnRef, 'image');
    Storage::disk('local')->put($mannequinRef, 'image');
    AiTask::factory()->create([
        'created_by_customer_id' => $owner->id, 'created_by_employee_id' => null,
        'task_type' => 'try_on', 'status' => 'succeeded', 'input' => ['operation' => 'try_on'],
        'result' => ['image_ref' => $tryOnRef],
    ]);
    Outfit::factory()->create([
        'customer_id' => $owner->id, 'created_by_customer_id' => $owner->id,
        'mannequin_image_ref' => $mannequinRef,
    ]);

    foreach ([$tryOnRef, $mannequinRef] as $ref) {
        $path = '/api/customer/system/files/preview?'.http_build_query(['file_ref' => $ref]);
        $this->actingAs($other, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
        $this->actingAs($owner, 'sanctum')->get($path)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
});

test('an uploader can delete an unused image but not one attached to an active garment', function () {
    Storage::fake('local');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $unused = $images->store(UploadedFile::fake()->image('unused.png'), 'customers', $owner->id, 'garment')['file_ref'];
    $used = $images->store(UploadedFile::fake()->image('used.png'), 'customers', $owner->id, 'garment')['file_ref'];
    Garment::factory()->create(['customer_id' => $owner->id, 'image_ref' => $used]);

    $this->actingAs($other, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $unused])
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $used])
        ->assertOk()->assertJsonPath('ret', 409);
    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $unused])
        ->assertOk()->assertJsonPath('data.deleted', true);
    Storage::disk('local')->assertExists($used);
    Storage::disk('local')->assertMissing($unused);
});
