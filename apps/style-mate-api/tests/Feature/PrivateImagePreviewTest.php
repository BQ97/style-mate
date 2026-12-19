<?php

use App\Jobs\ProcessRecognitionTask;
use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\Subject;
use App\Support\PublicImageStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('the removed preview endpoint does not expose uploaded images', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $ref = storeTestImage(UploadedFile::fake()->image('person.png'));
    $path = '/api/customer/system/files/preview?'.http_build_query(['file_ref' => $ref]);

    $this->get($path)->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($other, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->get('/api/customer/system/files/preview?file_ref=../.env')
        ->assertOk()->assertJsonPath('ret', 404);
});

test('uploads use the fixed public disk regardless of the configured default', function () {
    config()->set('filesystems.disks.archive', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/archive'),
        'visibility' => 'private',
    ]);
    Storage::fake('archive');
    Storage::fake('public');
    config()->set('filesystems.default', 'archive');
    $owner = Customer::factory()->create();

    $response = $this->actingAs($owner, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('person.png'),
        'purpose' => 'try_on',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ret', 200);
    $fileRef = $response->json('data.url');

    expect(Schema::hasTable('private_media_assets'))->toBeFalse();
    Storage::disk('archive')->assertMissing($fileRef);
    Storage::disk('public')->assertExists($fileRef);

    Queue::fake();
    config()->set('filesystems.default', 'archive');
    expect(app(PublicImageStore::class)->uploadedImageExists($fileRef))->toBeTrue();

    $garment = Garment::factory()->create(['customer_id' => $owner->id, 'store_id' => null, 'image_ref' => $fileRef]);
    $subject = Subject::factory()->create([
        'customer_id' => $owner->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $fileRef,
        'status' => 'succeeded',
    ]);
    $this->actingAs($owner, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $fileRef])
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending');
    $this->actingAs($owner, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id],
        'subject_id' => $subject->id,
    ])->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending');
    Queue::assertPushed(ProcessRecognitionTask::class);
    Queue::assertPushed(ProcessVisualTask::class);
    $this->assertDatabaseCount('ai_tasks', 2);
});

test('store garment records are shared within one store but never with another store', function () {
    Storage::fake('public');
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    $owner = Employee::factory()->create();
    $teammate = Employee::factory()->create();
    $outsider = Employee::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $owner->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $teammate->id]);
    StoreMembership::factory()->create(['store_id' => $otherStore->id, 'employee_id' => $outsider->id]);
    $ref = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'image_ref' => $ref]);
    $path = "/api/employee/wardrobe/items/{$garment->id}";

    $this->actingAs($teammate, 'sanctum')->get($path)->assertOk()->assertJsonPath('data.garment.image_ref', $ref);
    $this->actingAs($outsider, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 404);
    $owner->memberships()->where('store_id', $store->id)->update(['status' => 'removed']);
    $this->actingAs($owner, 'sanctum')->get($path)->assertOk()->assertJsonPath('ret', 403);
});

test('generated image references follow task and outfit visibility', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $tryOnRef = 'generated/try_on/1/12345678-1234-1234-1234-123456789abc.png';
    $mannequinRef = 'generated/mannequin/2/12345678-1234-1234-1234-123456789abc.png';
    Storage::disk('public')->put($tryOnRef, 'image');
    Storage::disk('public')->put($mannequinRef, 'image');
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $owner->id, 'created_by_employee_id' => null,
        'task_type' => 'try_on', 'status' => 'succeeded', 'input' => ['operation' => 'try_on'],
        'result' => ['image_ref' => $tryOnRef],
    ]);
    $outfit = Outfit::factory()->create([
        'customer_id' => $owner->id, 'created_by_customer_id' => $owner->id,
        'mannequin_image_ref' => $mannequinRef,
    ]);

    $this->actingAs($other, 'sanctum')->getJson("/api/customer/try-on/tasks/{$task->id}")->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->getJson("/api/customer/try-on/tasks/{$task->id}")->assertOk()->assertJsonPath('data.result.image_ref', $tryOnRef);
    $this->actingAs($other, 'sanctum')->getJson("/api/customer/outfits/{$outfit->id}")->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->getJson("/api/customer/outfits/{$outfit->id}")->assertOk()->assertJsonPath('data.outfit.mannequin_image_ref', $mannequinRef);
});

test('delete requests are refused without removing uploaded images', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $unused = storeTestImage(UploadedFile::fake()->image('unused.png'));
    $used = storeTestImage(UploadedFile::fake()->image('used.png'));
    Garment::factory()->create(['customer_id' => $owner->id, 'image_ref' => $used]);
    $employee = Employee::factory()->create();
    $employeeImage = storeTestImage(UploadedFile::fake()->image('avatar.png'));

    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $used])
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $unused])
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($employee, 'sanctum')->deleteJson('/api/employee/system/files', ['file_ref' => $employeeImage])
        ->assertOk()->assertJsonPath('ret', 404);
    Storage::disk('public')->assertExists($used);
    Storage::disk('public')->assertExists($unused);
    Storage::disk('public')->assertExists($employeeImage);
});

test('delete requests stay unavailable for images referenced by soft-deleted garments', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $fileRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $garment = Garment::factory()->create(['customer_id' => $owner->id, 'image_ref' => $fileRef]);
    $garment->delete();

    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $fileRef])
        ->assertOk()->assertJsonPath('ret', 404);

    Storage::disk('public')->assertExists($fileRef);
});

test('delete requests stay unavailable for images referenced by completed task history', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $fileRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    AiTask::factory()->create([
        'created_by_customer_id' => $owner->id,
        'created_by_employee_id' => null,
        'task_type' => 'recognition',
        'status' => 'succeeded',
        'input' => ['image_ref' => $fileRef],
    ]);

    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $fileRef])
        ->assertOk()->assertJsonPath('ret', 404);

    Storage::disk('public')->assertExists($fileRef);
});

test('delete requests leave unregistered legacy images untouched', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $fileRef = "customers/{$owner->id}/garment/12345678-1234-1234-1234-123456789abc.png";
    Storage::disk('public')->put($fileRef, 'legacy image');

    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $fileRef])
        ->assertOk()->assertJsonPath('ret', 404);

    Storage::disk('public')->assertExists($fileRef);
});

test('a legacy image on the current disk remains usable without registration', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $fileRef = "customers/{$owner->id}/garment/12345678-1234-1234-1234-123456789abc.png";
    Storage::disk('public')->put($fileRef, 'legacy image');
    $other = Customer::factory()->create();
    $this->actingAs($other, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $fileRef,
    ])->assertOk()->assertJsonPath('data.garment.image_ref', $fileRef);

    $this->actingAs($owner, 'sanctum')->deleteJson('/api/customer/system/files', ['file_ref' => $fileRef])
        ->assertOk()->assertJsonPath('ret', 404);
    Storage::disk('public')->assertExists($fileRef);
});
