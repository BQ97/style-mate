<?php

use App\Ai\Agents\RecognitionAgent;
use App\Jobs\ProcessRecognitionTask;
use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Models\Subject;
use App\Support\CurrentStore;
use App\Support\PublicImageStore;
use App\Support\RecognitionResultMapper;
use App\Support\VisualTaskIssuer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Image;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Prompts\ImagePrompt;
use RuntimeException;

uses(LazilyRefreshDatabase::class);

test('uploaded relative paths work through wardrobe recognition and try-on without image registration', function (string $role) {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    Queue::fake();
    $uploader = Customer::factory()->create();
    $actor = $role === 'customer' ? Customer::factory()->create() : Employee::factory()->create();
    $storeId = null;

    if ($role === 'employee') {
        $store = Store::factory()->create();
        $storeId = $store->id;
        StoreMembership::factory()->create(['employee_id' => $actor->id, 'store_id' => $store->id]);
        StoreSubscription::factory()->create(['store_id' => $store->id]);
    }

    $uploads = [];
    foreach (['garment.png', 'pants.png', 'person.png'] as $name) {
        $uploads[] = $this->actingAs($uploader, 'sanctum')
            ->post('/api/customer/system/upload', ['file' => UploadedFile::fake()->image($name)])
            ->assertOk()->assertJsonPath('ret', 200)->json('data.url');
    }
    [$garmentRef, $pantsRef, $personRef] = $uploads;
    $defaultSubjectAtSubmission = null;

    if ($role === 'customer') {
        $defaultSubject = Subject::factory()->create([
            'customer_id' => $actor->id,
            'image_ref' => $personRef,
            'status' => 'succeeded',
        ]);
        $actor->update(['default_subject_id' => $defaultSubject->id]);
        $defaultSubjectAtSubmission = $defaultSubject->id;
    }

    $subject = Subject::factory()->create([
        'customer_id' => $role === 'customer' ? $actor->id : null,
        'created_by_employee_id' => $role === 'employee' ? $actor->id : null,
        'store_id' => $storeId,
        'image_ref' => $personRef,
        'status' => 'succeeded',
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'studio',
        'current_clothing' => ['blue shirt', 'black trousers'],
        'appearance_gender' => 'female',
    ]);
    $registrationQueries = [];
    DB::listen(function ($query) use (&$registrationQueries): void {
        if (str_contains(strtolower($query->sql), 'private_media_assets')) {
            $registrationQueries[] = $query->sql;
        }
    });

    $garment = $this->actingAs($actor, 'sanctum')
        ->postJson("/api/{$role}/wardrobe/items", ['category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $garmentRef])
        ->assertOk()->assertJsonPath('ret', 200)->assertJsonPath('data.garment.image_ref', $garmentRef);
    $garmentId = $garment->json('data.garment.id');
    $this->assertDatabaseHas('garments', ['id' => $garmentId, 'image_ref' => $garmentRef]);
    $pantsId = $this->actingAs($actor, 'sanctum')
        ->postJson("/api/{$role}/wardrobe/items", ['category_id' => taxonomyOptionId('category', 'bottoms'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $pantsRef])
        ->assertOk()->json('data.garment.id');

    RecognitionAgent::fake([[
        'attributes' => ['category' => 'tops', 'subcategory' => null, 'color' => 'blue', 'secondary_color' => null, 'pattern' => null, 'seasons' => [], 'occasions' => []],
        'confidence' => ['category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9, 'secondary_color' => 0.9, 'pattern' => 0.9, 'seasons' => 0.9, 'occasions' => 0.9],
    ]]);
    $recognition = $this->actingAs($actor, 'sanctum')
        ->postJson("/api/{$role}/wardrobe/recognition-tasks", ['image_ref' => $garmentRef])
        ->assertOk()->assertJsonPath('ret', 200)->json('data.task_id');
    (new ProcessRecognitionTask($recognition))->handle(app(RecognitionResultMapper::class), app(PublicImageStore::class), app(CurrentStore::class));
    expect(AiTask::findOrFail($recognition)->input['image_ref'])->toBe($garmentRef);
    expect(AiTask::findOrFail($recognition)->status)->toBe('succeeded');
    RecognitionAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->first()->path === $garmentRef
        && $prompt->attachments->first()->disk === 'public');

    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);
    $tryOn = $this->actingAs($actor, 'sanctum')
        ->postJson("/api/{$role}/try-on/tasks", ['garment_ids' => [$garmentId, $pantsId], 'subject_id' => $subject->id])
        ->assertOk()->assertJsonPath('ret', 200)->json('data.task_id');
    (new ProcessVisualTask($tryOn))->handle(app(VisualTaskIssuer::class), app(PublicImageStore::class), app(CurrentStore::class));
    $task = AiTask::findOrFail($tryOn);
    expect($task->status)->toBe('succeeded')
        ->and($task->input['subject_id'])->toBe($subject->id)
        ->and($task->input['subject_image_ref'])->toBe($personRef)
        ->and($task->input['subject_analysis'])->toBe([
            'pose' => 'standing',
            'framing' => 'full body',
            'background' => 'studio',
            'current_clothing' => ['blue shirt', 'black trousers'],
            'appearance_gender' => 'female',
        ])
        ->and($task->input['default_subject_id_at_submission'] ?? null)->toBe($defaultSubjectAtSubmission)
        ->and($task->input['image_refs'])->toBe([$garmentRef, $pantsRef])
        ->and($task->input['garment_attributes'][0]['category'])->toBe('tops')
        ->and($task->input['inference_parameters']['seed'])->toBeInt()->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(4294967295)
        ->and($task->input['inference_parameters']['user'])->toBe('sm_'.substr(hash('sha256', "style-mate:{$role}:{$actor->id}"), 0, 32));
    $call = DB::table('ai_model_calls')->where('ai_task_id', $tryOn)->first();
    expect(json_decode($call->image_references, true))->toBe([$personRef, $garmentRef, $pantsRef])
        ->and($call->processed_image_count)->toBe(1);
    $detail = $this->actingAs($actor, 'sanctum')
        ->getJson("/api/{$role}/try-on/tasks/{$tryOn}")
        ->assertOk()
        ->assertJsonPath('data.subject_id', $subject->id)
        ->assertJsonPath('data.binding_status', $role === 'customer' ? 'replacement_pending' : 'not_applicable');
    Storage::disk('public')->assertExists($task->result['image_ref']);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('主体描述：真人；姿态：以主体照片为准；构图：以主体照片为准；背景：以主体照片为准')
        && ! $prompt->contains('standing')
        && ! $prompt->contains('full body')
        && ! $prompt->contains('studio')
        && ! $prompt->contains('当前服装')
        && ! $prompt->contains('blue shirt')
        && $prompt->contains('原有服装必须被完全替换')
        && ! $prompt->contains('外套')
        && ! $prompt->contains('丝袜应按参考图')
        && $prompt->contains('第 1 件是上衣，穿在上身，替换原有上身服装')
        && $prompt->contains('第 2 件是下装，穿在下身，替换原有下装'));
    expect($registrationQueries)->toBe([]);
})->with(['customer', 'employee']);

test('image references reject absolute URLs traversal and missing files', function (string $ref) {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/items', [
        'category_id' => taxonomyOptionId('category', 'tops'), 'source' => 'manual', 'title' => '测试衣物', 'image_ref' => $ref,
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/recognition-tasks', [
        'image_ref' => $ref,
    ])->assertOk()->assertJsonPath('ret', 422);
})->with(['https://example.com/image.png', '../image.png', '20261212/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png']);

test('try-on keeps complete subject analysis when pose framing and background are long', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $pose = str_repeat('正面站立', 10);
    $framing = str_repeat('全身取景', 10);
    $background = str_repeat('夜间街道', 10);
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
        'pose' => $pose,
        'framing' => $framing,
        'background' => $background,
    ]);
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id,
        'image_ref' => storeTestImage(UploadedFile::fake()->image('shirt.png')),
    ]);
    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);

    $taskId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', ['garment_ids' => [$garment->id], 'subject_id' => $subject->id])
        ->assertOk()
        ->json('data.task_id');
    (new ProcessVisualTask($taskId))->handle(app(VisualTaskIssuer::class), app(PublicImageStore::class), app(CurrentStore::class));

    $description = AiTask::findOrFail($taskId)->input['subject_description'];
    expect($description)
        ->toContain("姿态：{$pose}")
        ->toContain("构图：{$framing}")
        ->toContain("背景：{$background}");
    Image::assertGenerated(fn (ImagePrompt $prompt): bool => $prompt->contains($pose)
        && $prompt->contains($framing)
        && $prompt->contains($background));
});

test('try-on keeps UTF-8 subject analysis valid when a field ends with trimmed punctuation', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'image_ref' => $personRef,
        'status' => 'succeeded',
        'pose' => '正面站立。开',
        'framing' => '全身取景。',
        'background' => '摄影棚背景。',
    ]);
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id,
        'image_ref' => storeTestImage(UploadedFile::fake()->image('shirt.png')),
    ]);

    $taskId = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', ['garment_ids' => [$garment->id], 'subject_id' => $subject->id])
        ->assertOk()
        ->json('data.task_id');

    $input = AiTask::findOrFail($taskId)->input;
    expect($input['subject_description'])->toContain('姿态：正面站立。开')
        ->and(json_encode($input, JSON_THROW_ON_ERROR))->toBeString();
});

test('a customer queues a mannequin render for their outfit and cannot read another customer task', function (string $disk) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    Queue::fake();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
    expect(AiTask::findOrFail($created->json('data.task_id'))->input)
        ->toMatchArray([
            'subject_image_ref' => 'man/dummy.png',
            'subject_description' => '参考图中的假人。 正面直立，双臂自然下垂，双脚分开，头部朝向正前方。 全身取景，从头顶到脚部完整入镜，主体位于画面中央。 白色或浅灰色无缝摄影棚背景。 原有服装全部替换为衣物参考，不得保留原服装。',
            'image_mode' => 'composite',
            'template_version' => 'visual-generation-v4',
        ]);
    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('data.task_id', $created->json('data.task_id'));

    $this->actingAs($otherCustomer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('ret', 404);

    Queue::assertPushed(ProcessVisualTask::class, 1);
})->with(['public']);

test('visual task retries preserve the saved image mode template and inference options', function () {
    Storage::fake('public');
    Queue::fake();
    Storage::disk('public')->put('man/dummy.png', UploadedFile::fake()->image('dummy.png')->getContent());
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
        'status' => 'saved',
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id,
        'position' => 0,
        'item_snapshot' => outfitTopSnapshot($imageRef, ['category' => 'tops', 'color' => 'navy']),
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id,
        'position' => 1,
        'item_snapshot' => outfitBottomSnapshot($imageRef),
    ]);
    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();
    $task = AiTask::findOrFail($created->json('data.task_id'));
    $task->update(['input' => [
        ...$task->input,
        'image_mode' => 'separate',
        'template_version' => 'visual-generation-v1',
        'inference_parameters' => [
            'size' => '1024x1024',
            'num_inference_steps' => 6,
            'guidance_scale' => 1.5,
        ],
    ]]);
    $savedGenerationOptions = [
        'image_mode' => 'separate',
        'template_version' => 'visual-generation-v1',
        'inference_parameters' => [
            'size' => '1024x1024',
            'num_inference_steps' => 6,
            'guidance_scale' => 1.5,
        ],
    ];
    $requests = [];
    Image::fake(function (ImagePrompt $prompt) use (&$requests): string {
        $requests[] = [
            'prompt' => $prompt->prompt,
            'provider_options' => $prompt->providerOptions,
            'attachment_count' => $prompt->attachments->count(),
        ];

        if (count($requests) === 1) {
            throw new RuntimeException('Transient image provider failure.');
        }

        return base64_encode(UploadedFile::fake()->image('generated.png')->getContent());
    });
    $job = new ProcessVisualTask($task->id);

    expect(fn () => $job->handle(app(VisualTaskIssuer::class), app(PublicImageStore::class), app(CurrentStore::class)))
        ->toThrow(RuntimeException::class, 'Transient image provider failure.');
    expect(AiTask::findOrFail($task->id)->input)->toMatchArray($savedGenerationOptions);

    $job->handle(app(VisualTaskIssuer::class), app(PublicImageStore::class), app(CurrentStore::class));

    expect(AiTask::findOrFail($task->id)->status)->toBe('succeeded')
        ->and(AiTask::findOrFail($task->id)->input)->toMatchArray($savedGenerationOptions)
        ->and($requests)->toHaveCount(2);

    foreach ($requests as $request) {
        expect($request['provider_options'])->toBe($savedGenerationOptions['inference_parameters'])
            ->and($request['attachment_count'])->toBe(3)
            ->and($request['prompt'])->toContain('第一张附件是主体')
            ->and($request['prompt'])->toContain('衣物参考 1')
            ->and($request['prompt'])->toContain('类别: tops')
            ->and($request['prompt'])->toContain('主色: navy');
    }

    $attempts = DB::table('ai_task_attempts')
        ->where('ai_task_id', $task->id)
        ->orderBy('attempt_number')
        ->get();
    expect($attempts)->toHaveCount(2)
        ->and($attempts->pluck('status')->all())->toBe(['failed', 'succeeded'])
        ->and($attempts->pluck('image_mode')->all())->toBe(['separate', 'separate'])
        ->and($attempts->pluck('template_version')->all())->toBe(['visual-generation-v1', 'visual-generation-v1'])
        ->and($attempts->map(fn (object $attempt): array => json_decode($attempt->inference_parameters, true))->all())
        ->toBe([$savedGenerationOptions['inference_parameters'], $savedGenerationOptions['inference_parameters']]);

    $calls = DB::table('ai_model_calls')
        ->where('ai_task_id', $task->id)
        ->orderBy('id')
        ->get();
    expect($calls)->toHaveCount(2)
        ->and($calls->pluck('status')->all())->toBe(['failed', 'succeeded'])
        ->and($calls->pluck('processed_attachment_status')->all())->toBe(['available', 'available']);
    foreach ($calls as $call) {
        $references = json_decode($call->processed_attachment_references, true);
        expect($references)->toHaveCount(3)
            ->and($references[0])->toStartWith('ai-diagnostics/'.$task->id.'/')
            ->and($references[1])->toStartWith('ai-diagnostics/'.$task->id.'/')
            ->and($references[2])->toStartWith('ai-diagnostics/'.$task->id.'/');
        Storage::disk('public')->assertExists($references);
        expect(Storage::disk('public')->get($references[0]))
            ->toBe(Storage::disk('public')->get('man/dummy.png'))
            ->and(Storage::disk('public')->get($references[1]))
            ->toBe(Storage::disk('public')->get($imageRef));
    }
});

test('a mannequin task uses the default image provider and model', function () {
    Storage::fake('public');
    Storage::disk('public')->put('man/dummy.png', UploadedFile::fake()->image('dummy.png')->getContent());
    config()->set('ai.providers.custome-image.models.image.default', 'test-image-model');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    Image::fake([base64_encode(UploadedFile::fake()->image('generated.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    Image::assertGenerated(fn ($prompt): bool => $prompt->provider->name() === 'custome-image'
        && $prompt->model === 'test-image-model'
        && $prompt->contains('参考图中的假人'));
});

test('a draft outfit cannot queue a mannequin render', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'draft']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 422);
    Queue::assertNothingPushed();
});

test('a saved outfit with an invalid composition cannot queue a mannequin render', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('top.png'));
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id, 'created_by_customer_id' => $customer->id,
        'status' => 'saved', 'plan_gender' => 'male',
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id, 'position' => 0,
        'item_snapshot' => outfitTopSnapshot($imageRef, ['gender' => 'male']),
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('ai_tasks', 0);
    Queue::assertNothingPushed();
});

test('a saved outfit with an unconfirmed bottom type cannot queue a mannequin render', function (string $subcategory) {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('top.png'));
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id, 'created_by_customer_id' => $customer->id,
        'status' => 'saved', 'plan_gender' => 'female',
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id, 'position' => 0,
        'item_snapshot' => outfitTopSnapshot($imageRef, ['gender' => 'female']),
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id, 'position' => 1,
        'item_snapshot' => outfitBottomSnapshot($imageRef, ['gender' => 'female', 'subcategory' => $subcategory]),
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseCount('ai_tasks', 0);
    Queue::assertNothingPushed();
})->with(['short socks', '连衣裙']);

test('a configured image provider must support image generation before a task is queued', function () {
    Storage::fake('public');
    Queue::fake();
    config()->set('ai.default_for_images', 'deepseek');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('an employee queues one mannequin task for repeated requests and cannot render another store outfit', function () {
    Storage::fake('public');
    Queue::fake();
    $employee = Employee::factory()->create();
    $colleague = Employee::factory()->create();
    $store = Store::factory()->create();
    $otherStore = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $colleague->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    $foreign = Outfit::factory()->create(['store_id' => $otherStore->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'status' => 'saved']);

    $this->actingAs($colleague, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 404);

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

test('a configured mannequin task stores its result when the outfit has not changed', function (string $disk) {
    Storage::fake($disk);
    Storage::disk('public')->put('man/dummy.png', UploadedFile::fake()->image('dummy.png')->getContent());
    config()->set('filesystems.default', $disk);
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef, [
        'category' => 'tops', 'color' => 'white',
    ])]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    $generatedImage = UploadedFile::fake()->image('generated.png')->getContent();
    $providerOptions = null;
    Image::fake(function (ImagePrompt $prompt) use (&$providerOptions, $generatedImage): string {
        $providerOptions = $prompt->providerOptions;

        return base64_encode($generatedImage);
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();
    $task = AiTask::findOrFail($created->json('data.task_id'));
    $parameters = $task->input['inference_parameters'];
    expect($task->input['garment_attributes'])
        ->toBe([
            ['category' => 'tops', 'color' => 'white'],
            ['category' => 'bottoms', 'subcategory' => 'pants'],
        ])
        ->and($task->input['image_mode'])->toBe('composite')
        ->and($task->input['template_version'])->toBe('visual-generation-v4')
        ->and($parameters)->toBe([
            'size' => '1024x1024',
            'num_inference_steps' => 4,
            'guidance_scale' => 1,
            'seed' => $parameters['seed'],
            'user' => 'sm_'.substr(hash('sha256', 'style-mate:customer:'.$customer->id), 0, 32),
        ])
        ->and($parameters['seed'])->toBeInt()->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(4294967295);

    $resultRef = $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->json('data.result.image_ref');

    expect($providerOptions)->toBe($task->input['inference_parameters']);
    Storage::disk($disk)->assertExists($resultRef);
    expect(Storage::disk($disk)->get($resultRef))->toBe($generatedImage);
    expect($outfit->fresh()->mannequin_image_ref)->toBe($resultRef);
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $created->json('data.task_id'), 'attempt_number' => 1,
        'status' => 'succeeded', 'error_code' => null,
        'image_mode' => 'composite', 'template_version' => 'visual-generation-v4',
    ]);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('只生成一张图，画面里只有一个正面站立的假人')
        && $prompt->contains('1 白色上衣（上衣）')
        && $prompt->contains('2 裤子（下装）')
        && $prompt->contains('第1件白色上衣穿在上身')
        && $prompt->contains('第2件裤子穿在下身，保持裤腿和裤脚')
        && $prompt->attachments->count() === 1
        && $prompt->attachments->first() instanceof Base64Image);
})->with(['public']);

test('a late mannequin result cannot overwrite an edited outfit', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    $item = OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    $created = $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk();
    $item->update(['item_snapshot' => outfitTopSnapshot($imageRef, ['color' => 'red'])]);
    Image::fake();

    app(ProcessVisualTask::class, ['taskId' => $created->json('data.task_id')])->handle(
        app(VisualTaskIssuer::class),
        app(PublicImageStore::class),
        app(CurrentStore::class),
    );

    expect($outfit->fresh()->mannequin_image_ref)->toBeNull();
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-renders/'.$created->json('data.task_id'))
        ->assertJsonPath('data.error_code', 'stale_outfit');
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $created->json('data.task_id'), 'attempt_number' => 1,
        'status' => 'failed', 'error_code' => 'stale_outfit',
    ]);
    Image::assertNothingGenerated();
});

test('a customer can create and delete only their own try-on task without exposing the person photo', function (string $disk) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    Queue::fake();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id], 'subject_id' => $subject->id,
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
})->with(['public']);

test('an employee cannot use another employee subject for try-on', function (string $disk) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    Queue::fake();
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $personRef = $this->actingAs($otherEmployee, 'sanctum')->post('/api/employee/system/upload', [
        'file' => UploadedFile::fake()->image('person.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');
    $subject = Subject::factory()->create([
        'customer_id' => null,
        'created_by_employee_id' => $otherEmployee->id,
        'store_id' => $store->id,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'image_ref' => $garmentRef]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/try-on/tasks', ['garment_ids' => [$garment->id], 'subject_id' => $subject->id])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNotPushed(ProcessVisualTask::class);
})->with(['public']);

test('an employee reuses an in-progress request but cannot reuse a completed or deleted subject', function () {
    Storage::fake('public');
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['store_id' => $store->id, 'employee_id' => $employee->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $garment = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null,
        'created_by_employee_id' => $employee->id, 'image_ref' => $garmentRef,
    ]);
    $input = ['garment_ids' => [$garment->id], 'subject_id' => $subject->id];

    $first = $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()->assertJsonPath('data.status', 'pending');
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()->assertJsonPath('data.task_id', $first->json('data.task_id'));

    $task = AiTask::findOrFail($first->json('data.task_id'));
    $task->update(['status' => 'succeeded']);

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '员工试穿主体已使用，请上传本次照片后重试。');

    $task->delete();

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', $input)
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '员工试穿主体已使用，请上传本次照片后重试。');

    Queue::assertPushed(ProcessVisualTask::class, 1);
});

test('a configured try-on task deletes its result but retains the shared uploaded image', function (string $disk, mixed $applyValue) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    config()->set('ai.providers.custome-image.models.image.default', 'test-image-model');
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id, 'image_ref' => $garmentRef,
        'category' => 'tops', 'subcategory' => 'hoodie', 'color' => 'white',
    ]);
    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id],
        'subject_id' => $subject->id,
        'apply_as_default_subject' => $applyValue,
    ])->assertOk()->assertJsonPath('data.status', 'pending');
    $taskId = $created->json('data.task_id');
    $resultRef = $this->actingAs($customer, 'sanctum')->getJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()->assertJsonPath('data.status', 'succeeded')->json('data.result.image_ref');
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $taskId, 'attempt_number' => 1, 'status' => 'succeeded', 'error_code' => null,
    ]);
    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $subject->id,
    ]);
    Storage::disk($disk)->assertExists([$resultRef, $personRef]);
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('衣物参考 1 位于右侧居中区域')
        && $prompt->contains('子类别: 卫衣')
        && $prompt->contains('主色: 白色')
        && $prompt->provider->name() === 'custome-image'
        && $prompt->model === 'test-image-model'
        && $prompt->attachments->count() === 1
        && $prompt->attachments->first() instanceof Base64Image);
    $call = DB::table('ai_model_calls')->where('ai_task_id', $taskId)->first();
    expect($call)->not->toBeNull()
        ->and($call->processed_attachment_status)->toBe('available');
    $attachmentReferences = json_decode($call->processed_attachment_references, true);
    expect($attachmentReferences)->toHaveCount(1);
    Storage::disk($disk)->assertExists($attachmentReferences[0]);
    $this->actingAs($customer, 'sanctum')->deleteJson("/api/customer/try-on/tasks/{$taskId}")
        ->assertOk()->assertJsonPath('data.deleted', true);
    Storage::disk($disk)->assertMissing($resultRef);
    Storage::disk($disk)->assertExists($personRef);
    Storage::disk($disk)->assertMissing('ai-diagnostics/'.$taskId);
    $this->assertDatabaseMissing('ai_model_calls', ['ai_task_id' => $taskId]);
    $this->assertDatabaseMissing('ai_task_attempts', ['ai_task_id' => $taskId]);
})->with([
    ['public', true],
    ['public', 1],
    ['public', '1'],
]);

test('a successful try-on does not bind a default subject unless explicitly selected', function () {
    Storage::fake('public');
    config()->set('ai.providers.custome-image.models.image.default', 'test-image-model');
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id,
        'image_ref' => $garmentRef,
    ]);
    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id],
        'subject_id' => $subject->id,
    ])->assertOk()->assertJsonPath('data.status', 'pending');

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$created->json('data.task_id')}")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.binding_status', 'none');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => null,
    ]);
});

test('a try-on from an outfit uses its saved garment images in outfit order', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $topRef = storeTestImage(UploadedFile::fake()->image('top.png'));
    $bottomRef = storeTestImage(UploadedFile::fake()->image('bottom.png'));
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved',
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id, 'position' => 1,
        'item_snapshot' => ['image_ref' => $topRef, 'category' => 'tops', 'color' => 'white'],
    ]);
    OutfitItem::factory()->create([
        'outfit_id' => $outfit->id, 'position' => 0,
        'item_snapshot' => ['image_ref' => $bottomRef, 'subcategory' => 'flared_jeans', 'color' => 'black'],
    ]);
    Image::fake([base64_encode(UploadedFile::fake()->image('result.png')->getContent())]);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'outfit_id' => $outfit->id, 'subject_id' => $subject->id,
    ])->assertOk();
    expect(AiTask::findOrFail($created->json('data.task_id'))->input['garment_attributes'])
        ->toBe([
            ['subcategory' => 'flared_jeans', 'color' => 'black'],
            ['category' => 'tops', 'color' => 'white'],
        ]);

    $this->getJson('/api/customer/try-on/tasks/'.$created->json('data.task_id'))
        ->assertOk()->assertJsonPath('data.status', 'succeeded');
    Image::assertGenerated(fn ($prompt): bool => $prompt->contains('衣物参考 1 位于右上区域，衣物参考 2 位于右下区域')
        && $prompt->contains('衣物参考 1')
        && $prompt->contains('子类别: 喇叭牛仔裤')
        && $prompt->contains('主色: 黑色')
        && $prompt->contains('衣物参考 2')
        && $prompt->contains('类别: 上衣')
        && $prompt->contains('主色: 白色'));
});

test('a try-on task fails when selected garment is removed before queue execution', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $garmentRef]);
    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id], 'subject_id' => $subject->id,
    ])->assertOk();
    $garment->delete();
    Image::fake();

    app(ProcessVisualTask::class, ['taskId' => $created->json('data.task_id')])->handle(
        app(VisualTaskIssuer::class), app(PublicImageStore::class), app(CurrentStore::class),
    );

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/try-on/tasks/'.$created->json('data.task_id'))
        ->assertJsonPath('data.error_code', 'source_unavailable');
    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => null,
    ]);
    Image::assertNothingGenerated();
});

test('binding prompts only apply to new subjects and dismissed prompts stay dismissed', function () {
    $customer = Customer::factory()->create();
    $originalDefault = Subject::factory()->create(['customer_id' => $customer->id, 'status' => 'succeeded']);
    $currentDefault = Subject::factory()->create(['customer_id' => $customer->id, 'status' => 'succeeded']);
    $replacement = Subject::factory()->create(['customer_id' => $customer->id, 'status' => 'succeeded']);
    $customer->update(['default_subject_id' => $originalDefault->id]);

    $oldDefaultTask = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => [
            'operation' => 'try_on',
            'subject_id' => $originalDefault->id,
            'default_subject_id_at_submission' => $originalDefault->id,
        ],
        'result' => ['image_ref' => 'try-on/old-result.png'],
    ]);
    $replacementTask = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => [
            'operation' => 'try_on',
            'subject_id' => $replacement->id,
            'default_subject_id_at_submission' => $currentDefault->id,
        ],
        'result' => ['image_ref' => 'try-on/replacement-result.png'],
    ]);
    $customer->update(['default_subject_id' => $currentDefault->id]);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$oldDefaultTask->id}")
        ->assertOk()
        ->assertJsonPath('data.binding_status', 'none');

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$replacementTask->id}")
        ->assertOk()
        ->assertJsonPath('data.binding_status', 'replacement_pending');

    $otherCustomer = Customer::factory()->create();
    $this->actingAs($otherCustomer, 'sanctum')
        ->postJson("/api/customer/try-on/tasks/{$replacementTask->id}/dismiss-binding")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/try-on/tasks/{$replacementTask->id}/dismiss-binding")
        ->assertOk()
        ->assertJsonPath('data.binding_status', 'dismissed');

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks/{$replacementTask->id}")
        ->assertOk()
        ->assertJsonPath('data.binding_status', 'dismissed');
});

test('employee try-on history and result only include their own active task in the current store', function () {
    Storage::fake('public');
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
    $this->actingAs($employee, 'sanctum')->deleteJson("/api/employee/try-on/tasks/{$colleagueTask->id}")
        ->assertOk()->assertJsonPath('ret', 404);
    $this->assertDatabaseHas('ai_tasks', ['id' => $colleagueTask->id, 'deleted_at' => null]);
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
