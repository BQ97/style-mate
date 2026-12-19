<?php

use App\Ai\Agents\RecognitionAgent;
use App\Jobs\ProcessRecognitionTask;
use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\Outfit;
use App\Models\Subject;
use App\Support\CurrentStore;
use App\Support\PublicImageStore;
use App\Support\RecognitionResultMapper;
use App\Support\VisualTaskIssuer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Image;

uses(LazilyRefreshDatabase::class);

test('the public named disk accepts uploads with private visibility configured', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    config()->set('filesystems.disks.public.visibility', 'private');
    $customer = Customer::factory()->create();

    $fileRef = $this->actingAs($customer, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('photo.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    Storage::disk('public')->assertExists($fileRef);
    expect(app(PublicImageStore::class)->uploadedImageExists($fileRef))->toBeTrue();
});

test('uploads always use the public disk when a different default disk is configured', function () {
    config()->set('filesystems.disks.media_alias', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/media-alias'),
        'visibility' => 'public',
    ]);
    Storage::fake('media_alias');
    Storage::fake('public');
    config()->set('filesystems.default', 'media_alias');
    $customer = Customer::factory()->create();

    $fileRef = $this->actingAs($customer, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('photo.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    Storage::disk('public')->assertExists($fileRef);
    Storage::disk('media_alias')->assertMissing($fileRef);
    expect(app(PublicImageStore::class)->uploadedImageExists($fileRef))->toBeTrue();
});

test('an image on the public disk can be used by another user', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    $owner = Customer::factory()->create();
    $other = Customer::factory()->create();
    $fileRef = $this->actingAs($owner, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('photo.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    $this->actingAs($other, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $fileRef,
    ])->assertOk()->assertJsonPath('data.garment.image_ref', $fileRef);
    Storage::disk('public')->assertExists($fileRef);
});

test('an image on an old disk is unavailable to current-disk image operations', function () {
    config()->set('filesystems.disks.archive', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/archive'),
        'visibility' => 'private',
    ]);
    Storage::fake('archive');
    Storage::fake('local');
    config()->set('filesystems.default', 'archive');
    $fileRef = storeTestImage(UploadedFile::fake()->image('photo.png'));
    config()->set('filesystems.default', 'local');
    config()->set('filesystems.disks.archive.visibility', 'public');

    expect(app(PublicImageStore::class)->uploadedImageExists($fileRef))->toBeFalse();
    Storage::disk('archive')->assertExists($fileRef);
});

test('authenticated upload roles can use the public disk', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');

    foreach ([
        ['customer', Customer::factory()->create()],
        ['employee', Employee::factory()->create()],
        ['admin', Manager::factory()->create()],
    ] as [$role, $actor]) {
        $response = $this->actingAs($actor, 'sanctum')->post("/api/{$role}/system/upload", [
            'file' => UploadedFile::fake()->image('photo.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('ret', 200);
        Storage::disk('public')->assertExists($response->json('data.url'));
    }
});

test('public disk image references do not bypass wardrobe authentication', function () {
    Storage::fake('public');
    config()->set('filesystems.disks.exposed', config('filesystems.disks.public'));
    config()->set('filesystems.default', 'exposed');
    Storage::set('exposed', Storage::disk('public'));
    $customer = Customer::factory()->create();
    $employee = Employee::factory()->create();
    $ref = "customers/{$customer->id}/try_on/12345678-1234-1234-1234-123456789abc.png";
    Storage::disk('exposed')->put($ref, 'private');

    $body = ['category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $ref];
    $this->postJson('/api/customer/wardrobe/items', $body)->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs($employee, 'sanctum')->postJson('/api/customer/wardrobe/items', $body)
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', $body)
        ->assertOk()->assertJsonPath('ret', 200);
    Storage::disk('exposed')->assertExists($ref);
});

test('direct image storage accepts a public visibility disk', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'exposed');
    config()->set('filesystems.disks.exposed', config('filesystems.disks.public'));
    Storage::set('exposed', Storage::disk('public'));

    $fileRef = storeTestImage(UploadedFile::fake()->image('photo.png'));

    Storage::disk('exposed')->assertExists($fileRef);
});

test('uploads remain on the public disk when the configured default is private', function () {
    Storage::fake('local');
    Storage::fake('public');
    config()->set('filesystems.disks.archive', [
        'driver' => 'local',
        'root' => Storage::disk('local')->path(''),
        'visibility' => 'private',
    ]);
    Storage::set('archive', Storage::disk('local'));
    config()->set('filesystems.default', 'archive');
    $customer = Customer::factory()->create();
    $response = $this->actingAs($customer, 'sanctum')->post('/api/customer/system/upload', [
        'file' => UploadedFile::fake()->image('photo.png'), 'purpose' => 'try_on',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ret', 200);
    $ref = $response->json('data.url');

    expect(app(PublicImageStore::class)->uploadedImageExists($ref))->toBeTrue();
    Storage::disk('public')->assertExists($ref);
    Storage::disk('local')->assertMissing($ref);
    expect(config('filesystems.default'))->toBe('archive');
});

test('public disk allows shared image references while retaining resource and task ownership checks', function () {
    Storage::fake('public');
    Queue::fake();
    config()->set('filesystems.default', 'public');
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    $outfit->items()->create(['garment_id' => $garment->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($garmentRef)]);
    $outfit->items()->create(['position' => 1, 'item_snapshot' => outfitBottomSnapshot($garmentRef)]);

    $this->actingAs($other, 'sanctum')->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $garmentRef])
        ->assertOk()->assertJsonPath('ret', 200);
    $recognition = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $garmentRef])
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($other, 'sanctum')->getJson('/api/customer/ai-tasks/'.$recognition->json('data.task_id'))
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($other, 'sanctum')->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders")
        ->assertOk()->assertJsonPath('ret', 404);
    $render = $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders")
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($other, 'sanctum')->getJson('/api/customer/outfit-renders/'.$render->json('data.task_id'))
        ->assertOk()->assertJsonPath('ret', 404);
    $this->actingAs($other, 'sanctum')->postJson('/api/customer/try-on/tasks', ['garment_ids' => [$garment->id], 'subject_id' => $subject->id])
        ->assertOk()->assertJsonPath('ret', 422);
    $tryOn = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', ['garment_ids' => [$garment->id], 'subject_id' => $subject->id])
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($other, 'sanctum')->getJson('/api/customer/try-on/tasks/'.$tryOn->json('data.task_id'))
        ->assertOk()->assertJsonPath('ret', 404);

    Queue::assertPushed(ProcessRecognitionTask::class, 2);
    Queue::assertPushed(ProcessVisualTask::class, 2);
    Storage::disk('public')->assertExists([$garmentRef, $personRef]);
});

test('a visual task stores its generated image on the public disk', function () {
    Storage::fake('public');
    Storage::disk('public')->put('man/dummy.png', UploadedFile::fake()->image('dummy.png')->getContent());
    config()->set('filesystems.default', 'public');
    $customer = Customer::factory()->create();
    $ref = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    $outfit->items()->create(['position' => 1, 'item_snapshot' => ['image_ref' => $ref]]);
    $issuer = app(VisualTaskIssuer::class);
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null,
        'task_type' => 'outfit', 'outfit_id' => $outfit->id, 'status' => 'pending',
        'input' => [
            'operation' => 'mannequin_render',
            'subject_image_ref' => 'man/dummy.png',
            'subject_description' => 'A mannequin in the supplied reference image.',
            'image_mode' => 'composite',
            'image_refs' => [$ref],
            'fingerprint' => $issuer->fingerprint($outfit),
        ],
    ]);
    $generated = base64_encode(UploadedFile::fake()->image('generated.png')->getContent());
    Image::fake([$generated]);

    (new ProcessVisualTask($task->id))->handle($issuer, app(PublicImageStore::class), app(CurrentStore::class));

    $task->refresh();
    expect($task->status)->toBe('succeeded')
        ->and($task->error_code)->toBeNull()
        ->and($outfit->fresh()->mannequin_image_ref)->toBe($task->result['image_ref']);
    Storage::disk('public')->assertExists([$ref, $task->result['image_ref']]);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('主体为假人时保持无面部'));
});

test('queued recognition and visual tasks can use images on a public disk', function () {
    Storage::fake('public');
    Storage::disk('public')->put('man/dummy.png', UploadedFile::fake()->image('dummy.png')->getContent());
    config()->set('filesystems.default', 'public');
    Image::fake();
    RecognitionAgent::fake([[
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'seasons' => [], 'occasions' => [],
        ],
        'confidence' => [
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9, 'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]]);
    $customer = Customer::factory()->create();
    $images = app(PublicImageStore::class);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    $outfit->items()->create(['garment_id' => $garment->id, 'position' => 1, 'item_snapshot' => ['image_ref' => $garmentRef]]);
    $issuer = app(VisualTaskIssuer::class);

    foreach (['recognition', 'mannequin_render', 'try_on'] as $operation) {
        $input = match ($operation) {
            'recognition' => ['image_ref' => $garmentRef],
            'mannequin_render' => [
                'operation' => $operation,
                'subject_image_ref' => 'man/dummy.png',
                'subject_description' => 'A mannequin in the supplied reference image.',
                'image_mode' => 'composite',
                'image_refs' => [$garmentRef],
                'fingerprint' => $issuer->fingerprint($outfit),
            ],
            'try_on' => [
                'operation' => $operation,
                'subject_image_ref' => $personRef,
                'subject_description' => 'A person in the supplied reference image.',
                'image_mode' => 'composite',
                'image_refs' => [$garmentRef],
                'person_image_ref' => $personRef,
                'garment_ids' => [$garment->id],
            ],
        };
        $task = AiTask::factory()->create([
            'created_by_customer_id' => $customer->id,
            'created_by_employee_id' => null,
            'task_type' => $operation === 'mannequin_render' ? 'outfit' : $operation,
            'outfit_id' => $operation === 'mannequin_render' ? $outfit->id : null,
            'status' => 'pending',
            'input' => $input,
        ]);

        if ($operation === 'recognition') {
            (new ProcessRecognitionTask($task->id))->handle(app(RecognitionResultMapper::class), app(PublicImageStore::class), app(CurrentStore::class));
        } else {
            (new ProcessVisualTask($task->id))->handle($issuer, $images, app(CurrentStore::class));
        }

        expect($task->fresh()->status)->toBe('succeeded')
            ->and($task->fresh()->error_code)->toBeNull();

        if ($operation !== 'recognition') {
            Storage::disk('public')->assertExists($task->fresh()->result['image_ref']);
        }
    }

    RecognitionAgent::assertPromptedTimes(1);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('主体为假人时保持无面部'));
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('附图中左侧是主体'));
});
