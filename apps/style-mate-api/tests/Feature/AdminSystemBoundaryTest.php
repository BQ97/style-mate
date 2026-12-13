<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('admin system routes reject non-admin and disabled accounts', function () {
    $employee = Employee::factory()->create();
    $customer = Customer::factory()->create();
    $disabled = Manager::factory()->create(['status' => 'disabled']);

    $this->actingAs($employee, 'sanctum')->getJson('/api/admin/system/profile')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($customer, 'sanctum')->postJson('/api/admin/system/upload', [])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($disabled, 'sanctum')->getJson('/api/admin/system/profile')
        ->assertOk()->assertJsonPath('ret', 403);
});

test('active admin uploads an image and updates their own profile', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create(['name' => '原名']);
    $uploaded = $this->actingAs($manager, 'sanctum')->post('/api/admin/system/upload', [
        'file' => UploadedFile::fake()->image('avatar.webp'),
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ret', 200);
    $ref = $uploaded->json('data.url');
    Storage::disk('public')->assertExists($ref);
    expect($ref)->toMatch('/^\d{8}\/[a-f0-9]{32}\.webp$/');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/system/profile')
        ->assertOk()->assertJsonPath('data.admin.name', '原名');
    $this->actingAs($manager, 'sanctum')->patchJson('/api/admin/system/profile', ['name' => '新名', 'role' => 'employee'])
        ->assertOk()->assertJsonPath('data.admin.name', '新名');
    expect($manager->fresh()->role)->toBe('super_admin');
});

test('a disabled admin cannot receive a new login token', function () {
    $manager = Manager::factory()->create(['status' => 'disabled', 'password' => 'secret-password']);

    $this->postJson('/api/admin/auth/login', [
        'username' => $manager->email, 'password' => 'secret-password',
    ])->assertOk()->assertJsonPath('ret', 401);
    expect($manager->tokens()->count())->toBe(0);
});
