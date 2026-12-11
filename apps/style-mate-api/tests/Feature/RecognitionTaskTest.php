<?php

use App\Ai\Agents\RecognitionAgent;
use App\Jobs\ProcessRecognitionTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Support\CurrentStore;
use App\Support\PrivateImageStore;
use App\Support\RecognitionResultMapper;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;

uses(LazilyRefreshDatabase::class);

test('an employee creates one pending queued recognition task for their own image', function () {
    Storage::fake('local');
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'employees', $employee->id, 'garment')['file_ref'];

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

test('an employee cannot start recognition with another employee image', function () {
    Storage::fake('local');
    Queue::fake();
    $employee = Employee::factory()->create();
    $otherEmployee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'employees', $otherEmployee->id, 'garment')['file_ref'];

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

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

test('a customer recognition task uses the AI SDK default provider and model', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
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

    app(ProcessRecognitionTask::class, ['taskId' => $created->json('data.task_id')])->handle(
        app(RecognitionResultMapper::class),
        app(PrivateImageStore::class),
        app(CurrentStore::class),
    );

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/ai-tasks/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    RecognitionAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->name() === 'deepseek'
        && $prompt->model === 'deepseek-flash');
});

test('a configured recognition task stores mapped SDK output without unobservable fields', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    RecognitionAgent::fake([[
        'attributes' => [
            'category' => '上衣', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'seasons' => ['winter'], 'occasions' => [], 'brand' => 'fabricated',
        ],
        'confidence' => [
            'category' => 0.95, 'subcategory' => 0.8, 'color' => 0.9,
            'secondary_color' => 0.8, 'pattern' => 0.8,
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
        ->assertJsonPath('data.result.attributes.category', 'tops')
        ->assertJsonPath('data.result.attributes.brand', null)
        ->assertJsonPath('data.result.needs_review', false);

    RecognitionAgent::assertPromptedTimes(1);
});

test('a recognition task rejects a result when its image disappears during model processing', function () {
    Storage::fake('local');
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    RecognitionAgent::fake(function () use ($imageRef): array {
        Storage::disk('local')->delete($imageRef);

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
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.retry_after', 60);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()->assertJsonPath('ret', 503);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('AI task creation rejects a provider without text generation capability', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    config()->set('ai.default', 'typesafe');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});

test('production AI tasks reject a synchronous queue connection', function () {
    Storage::fake('local');
    Queue::fake();
    $customer = Customer::factory()->create();
    $imageRef = app(PrivateImageStore::class)->store(UploadedFile::fake()->image('coat.png'), 'customers', $customer->id, 'garment')['file_ref'];
    $this->app['env'] = 'production';
    config()->set('queue.default', 'sync');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/wardrobe/recognition-tasks', ['image_ref' => $imageRef])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
});
