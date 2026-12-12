<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('employee can view their profile and active store', function () {
    $employee = Employee::factory()->create([
        'name' => 'Kai Lin',
        'nickname' => 'Kai',
        'mobile' => '13800000001',
    ]);
    $store = Store::factory()->create([
        'name' => 'Central Studio',
        'created_by_employee_id' => $employee->id,
    ]);
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'status' => 'removed',
    ]);
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'active',
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/system/profile')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.employee.id', $employee->id)
        ->assertJsonPath('data.employee.name', 'Kai Lin')
        ->assertJsonPath('data.employee.nickname', 'Kai')
        ->assertJsonPath('data.employee.mobile', '13800000001')
        ->assertJsonPath('data.store.id', $store->id)
        ->assertJsonPath('data.store.name', 'Central Studio')
        ->assertJsonMissingPath('data.employee.role');
});

test('employee profile has no current store without an active membership', function () {
    $employee = Employee::factory()->create();
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'status' => 'pending',
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/system/profile')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.store', null);
});

test('employee can update only validated profile fields', function () {
    $employee = Employee::factory()->create([
        'name' => 'Old Name',
        'nickname' => 'Old Nickname',
        'mobile' => '13800000002',
        'role' => 'employee',
    ]);

    $this->actingAs($employee, 'sanctum')
        ->patchJson('/api/employee/system/profile', [
            'name' => 'New Name',
            'nickname' => 'New Nickname',
            'mobile' => '13800009999',
            'role' => 'admin',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.employee.id', $employee->id)
        ->assertJsonPath('data.employee.name', 'New Name')
        ->assertJsonPath('data.employee.nickname', 'New Nickname')
        ->assertJsonMissingPath('data.employee.mobile');

    $this->assertDatabaseHas('employees', [
        'id' => $employee->id,
        'name' => 'New Name',
        'nickname' => 'New Nickname',
        'mobile' => '13800000002',
        'role' => 'employee',
    ]);
});

test('employee can upload an image and receive its relative path', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();

    $response = $this->actingAs($employee, 'sanctum')
        ->post('/api/employee/system/upload', [
            'file' => UploadedFile::fake()->image('garment.png'),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mimeType', 'image/png');

    $fileRef = $response->json('data.url');

    expect($fileRef)->toMatch('/^\d{8}\/[a-f0-9]{32}\.png$/')
        ->and($response->json('data.size'))->toBeGreaterThan(0);

    Storage::disk('public')->assertExists($fileRef);
    expect(Schema::hasTable('private_media_assets'))->toBeFalse();
});

test('employee upload does not require a purpose', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();

    $this->actingAs($employee, 'sanctum')
        ->post('/api/employee/system/upload', [
            'file' => UploadedFile::fake()->image('garment.png'),
            'purpose' => 'unknown',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 200);
});

test('customer account cannot access the employee profile endpoint', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/employee/system/profile')
        ->assertOk()
        ->assertJsonPath('ret', 403)
        ->assertJsonPath('msg', '员工权限不足。');
});

test('a disabled employee receives 403 on private routes', function () {
    $employee = Employee::factory()->create(['status' => 'disabled']);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/system/profile')
        ->assertOk()
        ->assertJsonPath('ret', 403)
        ->assertJsonPath('msg', '员工权限不足。');
});

test('an administrator receives 403 on employee private routes', function () {
    $this->actingAs(new Manager, 'sanctum')
        ->getJson('/api/employee/system/profile')
        ->assertOk()
        ->assertJsonPath('ret', 403)
        ->assertJsonPath('msg', '员工权限不足。');
});

test('employee upload accepts a WebP image using the same validation and storage contract', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();

    $response = $this->actingAs($employee, 'sanctum')
        ->post('/api/employee/system/upload', [
            'file' => UploadedFile::fake()->image('garment.webp'),
            'purpose' => 'garment',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.mimeType', 'image/webp');

    Storage::disk('public')->assertExists($response->json('data.url'));
});
