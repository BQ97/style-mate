<?php

use App\Models\Customer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a customer uploads an image and receives its relative storage path', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/system/upload', [
            'file' => UploadedFile::fake()->image('self.png'),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mimeType', 'image/png');

    $fileRef = $response->json('data.url');

    Storage::disk('public')->assertExists($fileRef);
    expect($fileRef)->toMatch('/^\d{8}\/[a-f0-9]{32}\.png$/');
    expect(Schema::hasTable('private_media_assets'))->toBeFalse();
});

test('a customer upload rejects an image named as a text file', function () {
    $customer = Customer::factory()->create();
    $image = UploadedFile::fake()->image('self.png');

    $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/system/upload', [
            'file' => UploadedFile::fake()->createWithContent('self.txt', $image->getContent()),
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

test('a customer profile stores garment gender preference without treating it as a permission', function () {
    $customer = Customer::factory()->create(['gender' => null]);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/system/profile')
        ->assertOk()->assertJsonPath('data.customer.gender', null);

    $this->actingAs($customer, 'sanctum')->patchJson('/api/customer/system/profile', ['gender' => 'female'])
        ->assertOk()->assertJsonPath('data.customer.gender', 'female');

    expect($customer->fresh()->gender)->toBe('female');

    $this->actingAs($customer, 'sanctum')->patchJson('/api/customer/system/profile', ['gender' => 'unisex'])
        ->assertOk()->assertJsonPath('ret', 422);

    expect($customer->fresh()->gender)->toBe('female');
});
