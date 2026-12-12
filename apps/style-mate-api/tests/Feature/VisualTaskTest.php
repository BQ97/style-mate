<?php

use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Support\CurrentStore;
use App\Support\PrivateImageStore;
use App\Support\VisualTaskIssuer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Image;

uses(LazilyRefreshDatabase::class);

test('a customer queues a mannequin render for their outfit and cannot read another customer task', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'item_snapshot' => ['image_ref' => $imageRef]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('data.task_id', $created->json('data.task_id'));

    $this->actingAs($otherCustomer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('ret', 404);

    Queue::assertPushed(ProcessVisualTask::class, 1);
});

test('a mannequin task uses the default image provider and model', function () {
    Storage::fake('local');
    config()->set('ai.providers.custome-image.models.image.default', 'test-image-model');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);
    Image::fake([base64_encode(UploadedFile::fake()->image('generated.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    Image::assertGenerated(fn ($prompt): bool => $prompt->provider->name() === 'custome-image'
        && $prompt->model === 'test-image-model');
});

test('a draft outfit cannot queue a mannequin render', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'draft']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 422);
    Queue::assertNothingPushed();
});

test('a configured image provider must support image generation before a task is queued', function () {
    Storage::fake('local');
    Queue::fake();
    config()->set('ai.default_for_images', 'deepseek');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('an employee queues one mannequin task for repeated requests and cannot render another store outfit', function () {
    Storage::fake('local');
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'employees', $employee->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);
    $foreign = Outfit::factory()->create(['store_id' => $otherStore->id, 'customer_id' => null, 'status' => 'saved']);

    $first = $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('data.task_id', $first->json('data.task_id'));
    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$foreign->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 404);
    Queue::assertPushed(ProcessVisualTask::class, 1);
});

test('a configured mannequin task stores a private result when the outfit has not changed', function () {
    Storage::fake('local');
    config()->set('filesystems.default', 'public');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);
    $generatedImage = UploadedFile::fake()->image('generated.png')->getContent();
    Image::fake([base64_encode($generatedImage)]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();

    $resultRef = $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->json('data.result.image_ref');

    Storage::disk('local')->assertExists($resultRef);
    expect(Storage::disk('local')->get($resultRef))->toBe($generatedImage);
    expect($outfit->fresh()->mannequin_image_ref)->toBe($resultRef);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('faceless retail mannequin')
        && $prompt->attachments->pluck('path')->all() === [$imageRef]
        && $prompt->attachments->pluck('disk')->all() === ['local']);
});

test('a late mannequin result cannot overwrite an edited outfit', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    $item = OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $imageRef]]);
    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();
    $item->update(['item_snapshot' => ['image_ref' => $imageRef, 'color' => 'red']]);
    Image::fake();

    app(ProcessVisualTask::class, ['taskId' => $created->json('data.task_id')])->handle(
        app(VisualTaskIssuer::class),
        app(PrivateImageStore::class),
        app(CurrentStore::class),
    );

    expect($outfit->fresh()->mannequin_image_ref)->toBeNull();
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertJsonPath('data.error_code', 'stale_outfit');
    Image::assertNothingGenerated();
});

test('a customer can create and delete only their own try-on task without exposing the person photo', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $personRef = $images->store(UploadedFile::fake()->image('person.png'), 'customers', $customer->id, 'try_on')['file_ref'];
    $garmentRef = $images->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id], 'person_image_ref' => $personRef,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    $taskId = $created->json('data.task_id');
    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()
        ->assertJsonMissing(['person_image_ref' => $personRef]);

    $this->actingAs($otherCustomer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($customer, 'sanctum')
        ->deleteJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertJsonPath('ret', 404);

    Queue::assertPushed(ProcessVisualTask::class, 1);
});

test('an employee cannot use another employees person photo for try-on', function () {
    Storage::fake('local');
    Queue::fake();
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $personRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('person.png'), 'employees', $otherEmployee->id, 'try_on')['file_ref'];
    $garmentRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('shirt.png'), 'employees', $employee->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'image_ref' => $garmentRef]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/try-on/tasks', ['garment_ids' => [$garment->id], 'person_image_ref' => $personRef])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
});

test('an employee queues a private try-on once for their current store garment', function () {
    Storage::fake('local');
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    $images = app(PrivateImageStore::class);
    $personRef = $images->store(UploadedFile::fake()->image('person.png'), 'employees', $employee->id, 'try_on')['file_ref'];
    $garmentRef = $images->store(UploadedFile::fake()->image('coat.png'), 'employees', $employee->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null,
        'created_by_employee_id' => $employee->id, 'image_ref' => $garmentRef,
    ]);
    $input = ['garment_ids' => [$garment->id], 'person_image_ref' => $personRef];

    $first = $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()->assertJsonPath('data.task_id', $first->json('data.task_id'));
    Queue::assertPushed(ProcessVisualTask::class, 1);
});

test('a configured try-on task saves a private result and deleting it cleans the person image', function () {
    Storage::fake('local');
    config()->set('filesystems.default', 'public');
    config()->set('ai.providers.custome-image.models.image.default', 'test-image-model');
    $customer = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $personRef = $images->store(UploadedFile::fake()->image('person.png'), 'customers', $customer->id, 'try_on')['file_ref'];
    $garmentRef = $images->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);
    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id], 'person_image_ref' => $personRef,
    ])->assertOk()->assertJsonPath('data.status', 'pending');
    $taskId = $created->json('data.task_id');
    $resultRef = $this->actingAs($customer, 'sanctum')->getJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()->assertJsonPath('data.status', 'succeeded')->json('data.result.image_ref');
    Storage::disk('local')->assertExists([$resultRef, $personRef]);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('person in the first reference photo')
        && $prompt->provider->name() === 'custome-image'
        && $prompt->model === 'test-image-model'
        && $prompt->attachments->pluck('path')->all() === [
            $personRef,
            $garmentRef,
        ]
        && $prompt->attachments->pluck('disk')->all() === ['local', 'local']);

    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    Storage::disk('local')->assertMissing([$resultRef, $personRef]);
});

test('a try-on task fails when selected garment is removed before queue execution', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $images = app(PrivateImageStore::class);
    $personRef = $images->store(UploadedFile::fake()->image('person.png'), 'customers', $customer->id, 'try_on')['file_ref'];
    $garmentRef = $images->store(UploadedFile::fake()->image('shirt.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);
    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id], 'person_image_ref' => $personRef,
    ])->assertOk();
    $garment->delete();
    Image::fake();

    app(ProcessVisualTask::class, ['taskId' => $created->json('data.task_id')])->handle(
        app(VisualTaskIssuer::class), app(PrivateImageStore::class), app(CurrentStore::class),
    );

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/try-on/tasks/'.$created->json('data.task_id'))
        ->assertJsonPath('data.error_code', 'source_unavailable');
    Image::assertNothingGenerated();
});

test('employee try-on history and result only include their own active task in the current store', function () {
    Storage::fake('local');
    $employee = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $colleague->id]);
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'title' => '门店试穿']);
    $own = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null,
        'store_id' => $store->id, 'outfit_id' => $outfit->id,
        'task_type' => 'try_on', 'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'person_image_ref' => 'private-person'],
        'result' => ['image_ref' => 'generated/try_on/1/result.png'],
    ]);
    $colleagueTask = AiTask::factory()->create([
        'created_by_employee_id' => $colleague->id, 'created_by_customer_id' => null,
        'store_id' => $store->id, 'task_type' => 'try_on', 'input' => ['operation' => 'try_on'],
    ]);
    $otherOperation = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null,
        'store_id' => $store->id, 'task_type' => 'outfit', 'input' => ['operation' => 'mannequin_render'],
    ]);

    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/try-on/tasks')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.task_id', $own->id)
        ->assertJsonPath('data.data.0.outfit.title', '门店试穿')
        ->assertJsonMissing(['person_image_ref' => 'private-person']);
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/try-on/tasks/{$colleagueTask->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/try-on/tasks/{$otherOperation->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/outfit-renders/{$own->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/outfit-renders/{$otherOperation->id}")
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($employee, 'sanctum')->getJson("/api/employee/try-on/tasks/{$own->id}")
        ->assertOk()->assertJsonPath('data.result.image_ref', 'generated/try_on/1/result.png');
    $this->actingAs($employee, 'sanctum')->deleteJson("/api/employee/try-on/tasks/{$own->id}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    $this->actingAs($employee, 'sanctum')->getJson('/api/employee/try-on/tasks')
        ->assertOk()->assertJsonPath('data.total', 0);
});
