<?php

use App\Ai\Agents\RecognitionAgent;
use App\Jobs\ProcessRecognitionTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Support\CurrentStore;
use App\Support\PublicImageStore;
use App\Support\RecognitionResultMapper;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;

uses(LazilyRefreshDatabase::class);

test('a customer or employee uploads one garment image and creates one recognition task', function (string $role) {
    Storage::fake('public');
    Queue::fake();
    $actor = $role === 'customer' ? Customer::factory()->create() : Employee::factory()->create();

    if ($role === 'employee') {
        $store = Store::factory()->create();
        StoreMembership::factory()->create(['employee_id' => $actor->id, 'store_id' => $store->id]);
    }

    $response = $this->actingAs($actor, 'sanctum')
        ->post("/api/{$role}/wardrobe/recognition-tasks", [
            'file' => UploadedFile::fake()->image('coat.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.is_simulated', false);

    $imageRef = $response->json('data.image_url');
    $taskId = $response->json('data.task_id');

    expect($imageRef)->toBeString()->not->toBe('');
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $taskId,
        'task_type' => 'recognition',
        'operation' => 'recognition',
        'status' => 'pending',
        'is_simulated' => false,
    ]);
    expect(AiTask::findOrFail($taskId)->input['image_ref'])->toBe($imageRef);
    Storage::disk('public')->assertExists($imageRef);
    Queue::assertPushed(ProcessRecognitionTask::class, 1);
    $this->assertDatabaseCount('ai_tasks', 1);
})->with(['customer', 'employee']);

test('a failed queue dispatch retains an image shared by another recognition task', function () {
    Storage::fake('public');
    Queue::fake();
    $firstCustomer = Customer::factory()->create();
    $secondCustomer = Customer::factory()->create();
    $file = UploadedFile::fake()->image('coat.png');

    $first = $this->actingAs($firstCustomer, 'sanctum')
        ->post('/api/customer/wardrobe/recognition-tasks', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('ret', 200);
    $imageRef = $first->json('data.image_url');

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue unavailable'));
    app()->instance(Dispatcher::class, $dispatcher);

    $failed = $this->actingAs($secondCustomer, 'sanctum')
        ->post('/api/customer/wardrobe/recognition-tasks', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('ret', 503)
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'queue_error');

    Storage::disk('public')->assertExists($imageRef);
    expect($failed->json('data.task_id'))->toBeInt();
    $this->assertDatabaseCount('ai_tasks', 2);
    $this->assertDatabaseHas('ai_tasks', [
        'created_by_customer_id' => $secondCustomer->id,
        'status' => 'failed',
        'error_code' => 'queue_error',
    ]);
});

test('an employee creates one pending queued recognition task for their own image', function () {
    Storage::fake('public');
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));

    $first = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.is_simulated', false);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('data.task_id', $first->json('data.task_id'));

    Queue::assertPushed(ProcessRecognitionTask::class, 1);
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $first->json('data.task_id'),
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'pending',
        'is_simulated' => false,
    ]);
});

test('an employee can start recognition with another employee image', function (string $disk) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    Queue::fake();
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = $this->actingAs($otherEmployee, 'sanctum')->post('/api/employee/system/upload', [
        'file' => UploadedFile::fake()->image('coat.png'),
    ])->assertOk()->assertJsonPath('ret', 200)->json('data.url');

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    Queue::assertPushed(ProcessRecognitionTask::class);
    $this->assertDatabaseCount('ai_tasks', 1);
})->with(['public']);

test('recognition status is visible only to its creator and only for the recognition type', function () {
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreMembership::factory()->create(['employee_id' => $otherEmployee->id, 'store_id' => $store->id]);
    $task = AiTask::factory()->create(['created_by_customer_id' => null, 'created_by_employee_id' => $employee->id, 'store_id' => $store->id]);
    $otherType = AiTask::factory()->create(['created_by_customer_id' => null, 'created_by_employee_id' => $employee->id, 'store_id' => $store->id, 'task_type' => 'outfit']);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.result', null);

    $this->actingAs($otherEmployee, 'sanctum')
        ->getJson("/api/employee/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/ai-tasks/{$otherType->id}")
        ->assertOk()
        ->assertJsonPath('ret', 404);
});

test('a customer recognition task uses the AI SDK default provider and model', function (string $disk) {
    Storage::fake($disk);
    config()->set('filesystems.default', $disk);
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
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

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    $job = app(ProcessRecognitionTask::class, ['taskId' => $created->json('data.task_id')]);
    $job->handle(
        app(RecognitionResultMapper::class),
        app(PublicImageStore::class),
        app(CurrentStore::class),
    );
    $job->handle(app(RecognitionResultMapper::class), app(PublicImageStore::class), app(CurrentStore::class));

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/ai-tasks/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    RecognitionAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->name() === 'deepseek'
        && $prompt->model === 'deepseek-flash');
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $created->json('data.task_id'), 'attempt_number' => 1,
        'status' => 'succeeded', 'error_code' => null,
        'provider' => 'deepseek', 'model' => 'deepseek-flash',
    ]);
    $this->assertDatabaseCount('ai_task_attempts', 1);
})->with(['public']);

test('recognition execution exceptions leave separate sanitized attempts for queue retries', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake(fn () => throw new RuntimeException('private provider response'));
    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef]);
    $taskId = $created->json('data.task_id');
    $job = new ProcessRecognitionTask($taskId);

    foreach ([1, 2] as $number) {
        expect(fn () => $job->handle(app(RecognitionResultMapper::class), app(PublicImageStore::class), app(CurrentStore::class)))
            ->toThrow(RuntimeException::class, 'private provider response');
        $this->assertDatabaseHas('ai_task_attempts', [
            'ai_task_id' => $taskId, 'attempt_number' => $number, 'status' => 'failed', 'error_code' => 'execution_error',
        ]);
    }

    $job->failed(new RuntimeException('private provider response'));
    DB::table('ai_task_attempts')->where('ai_task_id', $taskId)->where('attempt_number', 2)->update([
        'provider' => 'private-provider-details', 'model' => 'private-model-details',
    ]);
    $this->actingAs(Manager::factory()->create(), 'sanctum')->getJson("/api/admin/ai-tasks/{$taskId}")
        ->assertOk()->assertJsonPath('data.task.recorded_attempt_count', 2)
        ->assertJsonPath('data.task.attempts.0.attempt_number', 2)
        ->assertJsonPath('data.task.attempts.0.error_code', 'execution_error')
        ->assertJsonPath('data.task.attempts.0.provider', 'private-provider-details')
        ->assertJsonPath('data.task.attempts.0.model', 'private-model-details')
        ->assertDontSee('private provider response')
        ->assertDontSee($imageRef);
    Queue::assertPushed(ProcessRecognitionTask::class, 1);
});

test('a configured recognition task stores mapped SDK output without unobservable fields', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake([[
        'suggested_title' => '  蓝色基础款上衣  ',
        'attributes' => [
            'category' => '上衣', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['winter'], 'occasions' => [], 'brand' => 'fabricated',
        ],
        'confidence' => [
            'suggested_title' => 0.9,
            'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
            'secondary_color' => 0.8, 'pattern' => 0.8,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.8,
        ],
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/ai-tasks/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.suggested_title', '蓝色基础款上衣')
        ->assertJsonPath('data.result.attributes.category', 'tops')
        ->assertJsonPath('data.result.attributes.brand', null)
        ->assertJsonPath('data.result.needs_review', false);

    $this->assertDatabaseCount('garments', 0);
    RecognitionAgent::assertPromptedTimes(1);
});

test('a recognition task keeps the user submitted title on confirmation and never auto-creates a garment', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake([[
        'suggested_title' => '模型建议标题',
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['winter'], 'occasions' => [],
        ],
        'confidence' => [
            'suggested_title' => 0.92,
            'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
            'secondary_color' => 0.8, 'pattern' => 0.8,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.8,
        ],
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk();
    $taskId = $created->json('data.task_id');

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/ai-tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.suggested_title', '模型建议标题');

    $this->assertDatabaseCount('garments', 0);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'),
            'source' => 'recognition',
            'recognition_task_id' => $taskId,
            'image_ref' => $imageRef,
            'title' => '用户确认标题',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.title', '用户确认标题');

    $this->assertDatabaseHas('garments', ['recognition_task_id' => $taskId, 'title' => '用户确认标题']);
});

test('a recognition task with an unreliable suggested title drops it for manual entry', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake([[
        'suggested_title' => str_repeat('衣', 51),
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['winter'], 'occasions' => [],
        ],
        'confidence' => [
            'suggested_title' => 0.9,
            'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
            'secondary_color' => 0.8, 'pattern' => 0.8,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.8,
        ],
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/ai-tasks/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.suggested_title', null)
        ->assertJsonPath('data.result.needs_review', true);

    $this->assertDatabaseCount('garments', 0);
});

test('a recognition task with invalid suggested title fails safely and allows manual entry', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake([[
        'suggested_title' => ['非法标题'],
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['winter'], 'occasions' => [],
        ],
        'confidence' => [
            'suggested_title' => 0.9,
            'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
            'secondary_color' => 0.8, 'pattern' => 0.8,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.8,
        ],
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk();
    $taskId = $created->json('data.task_id');

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/ai-tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_model_output')
        ->assertJsonPath('data.result', null);

    $this->actingAs(Manager::factory()->create(), 'sanctum')
        ->getJson("/api/admin/ai-tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.task.error_code', 'invalid_model_output')
        ->assertJsonPath('data.task.business_detail.suggested_title', null);

    $this->assertDatabaseCount('garments', 0);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/items', [
            'category_id' => taxonomyOptionId('category', 'tops'),
            'source' => 'manual',
            'image_ref' => $imageRef,
            'title' => '手工录入标题',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.garment.title', '手工录入标题');
});

test('a recognition task rejects a result when its image disappears during model processing', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    RecognitionAgent::fake(function () use ($imageRef): array {
        Storage::disk('public')->delete($imageRef);

        return [
            'attributes' => [
                'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
                'secondary_color' => null, 'pattern' => null,
                'seasons' => [], 'occasions' => [], 'brand' => null,
            ],
            'confidence' => [
                'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
                'secondary_color' => 0.8, 'pattern' => 0.8,
                'seasons' => 0.8, 'occasions' => 0.8,
            ],
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/ai-tasks/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'source_unavailable')
        ->assertJsonPath('data.result', null);
});

test('AI tasks reject queue settings whose retry window is shorter than the job timeout', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.retry_after', 60);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()->assertJsonPath('ret', 503);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('file recognition rejects queue settings without storing a half-finished image', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.retry_after', 60);

    $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/wardrobe/recognition-tasks', [
            'file' => UploadedFile::fake()->image('coat.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    $this->assertDatabaseCount('ai_tasks', 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('AI task creation rejects a provider without text generation capability', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    config()->set('ai.default', 'typesafe');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('production AI tasks reject a synchronous queue connection', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('coat.png'));
    $this->app['env'] = 'production';
    config()->set('queue.default', 'sync');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});
