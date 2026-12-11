<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Support\PrivateImageStore;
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
    $this->actingAs($customer, 'sanctum')->postJson('/api/admin/system/files', [])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($disabled, 'sanctum')->getJson('/api/admin/system/profile')
        ->assertOk()->assertJsonPath('ret', 403);
});

test('active admin uploads a purpose-scoped private image and updates their own profile', function () {
    Storage::fake('local');
    $manager = Manager::factory()->create(['name' => '原名']);
    $uploaded = $this->actingAs($manager, 'sanctum')->post('/api/admin/system/files', [
        'file' => UploadedFile::fake()->image('avatar.webp'), 'purpose' => 'avatar',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ret', 200);
    $ref = $uploaded->json('data.file_ref');
    expect(app(PrivateImageStore::class)->belongsTo($ref, 'managers', $manager->id, 'avatar'))->toBeTrue();
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/system/profile')
        ->assertOk()->assertJsonPath('data.admin.name', '原名');
    $this->actingAs($manager, 'sanctum')->patchJson('/api/admin/system/profile', ['name' => '新名', 'role' => 'employee'])
        ->assertOk()->assertJsonPath('data.admin.name', '新名');
    expect($manager->fresh()->role)->toBe('super_admin');
});

test('a disabled admin cannot receive a new login token', function () {
    $manager = Manager::factory()->create(['status' => 'disabled', 'password' => 'secret-password']);

    $this->postJson('/api/admin/auth/login', [
        'email' => $manager->email, 'password' => 'secret-password',
    ])->assertOk()->assertJsonPath('ret', 401);
    expect($manager->tokens()->count())->toBe(0);
});
