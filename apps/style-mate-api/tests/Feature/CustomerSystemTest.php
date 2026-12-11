<?php

use App\Models\Customer;
use App\Support\PrivateImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer uploads a private person image scoped to their account and purpose', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/system/files', [
            'file' => UploadedFile::fake()->image('self.png'),
            'purpose' => 'try_on',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mime_type', 'image/png');

    $fileRef = $response->json('data.file_ref');

    Storage::disk('local')->assertExists($fileRef);
    expect(app(PrivateImageStore::class)->belongsTo($fileRef, 'customers', $customer->id, 'try_on'))->toBeTrue()
        ->and(app(PrivateImageStore::class)->belongsTo($fileRef, 'customers', $otherCustomer->id, 'try_on'))->toBeFalse();
});

test('a customer upload rejects an image named as a text file', function () {
    $customer = Customer::factory()->create();
    $image = UploadedFile::fake()->image('self.png');

    $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/system/files', [
            'file' => UploadedFile::fake()->createWithContent('self.txt', $image->getContent()),
            'purpose' => 'try_on',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '上传文件必须是图片。');
});

test('a customer can read and edit only their own profile fields', function () {
    $customer = Customer::factory()->create(['name' => '原名', 'mobile' => '13800000000']);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/system/profile')
        ->assertOk()->assertJsonPath('data.customer.name', '原名')
        ->assertJsonPath('data.customer.mobile', '13800000000');
    $this->actingAs($customer, 'sanctum')->patchJson('/api/customer/system/profile', [
        'name' => '新名', 'mobile' => '13900000000', 'status' => 'disabled',
    ])->assertOk()->assertJsonPath('data.customer.name', '新名')
        ->assertJsonMissingPath('data.customer.mobile');
    expect($customer->fresh()->mobile)->toBe('13800000000')
        ->and($customer->fresh()->status)->toBe('active');
});
