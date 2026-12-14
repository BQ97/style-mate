<?php

use App\Ai\Agents\SubjectAnalysisAgent;
use App\Jobs\ProcessVisualTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

uses(LazilyRefreshDatabase::class);

test('a customer can synchronously upload and analyze one person subject', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'indoor',
        'current_clothing' => ['blue shirt', 'black trousers'],
    ]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonStructure(['data' => ['image_url', 'subject_id', 'subject_analysis_task_id']]);

    $subjectId = $response->json('data.subject_id');
    $taskId = $response->json('data.subject_analysis_task_id');

    $this->assertDatabaseHas('subjects', [
        'id' => $subjectId,
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'indoor',
        'subject_analysis_task_id' => $taskId,
    ]);
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $taskId,
        'created_by_customer_id' => $customer->id,
        'task_type' => 'recognition',
        'operation' => 'subject_recognition',
        'status' => 'succeeded',
        'is_simulated' => false,
    ]);
    $this->assertDatabaseCount('ai_tasks', 1);
    expect($this->app['db']->table('ai_tasks')->where('task_type', 'try_on')->count())->toBe(0);
});

test('an employee subject belongs to the active store without binding a consumer account', function () {
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'active',
    ]);
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'waist up',
        'background' => 'studio',
        'current_clothing' => ['white shirt'],
    ]]);

    $this->actingAs($employee, 'sanctum')
        ->post('/api/employee/subjects', [
            'file' => UploadedFile::fake()->image('employee-person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    $this->assertDatabaseHas('subjects', [
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'succeeded',
    ]);
});

test('subject model failure leaves one failed task and subject without try-on tasks', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $garmentRef = storeTestImage(UploadedFile::fake()->image('garment.png'));
    $garment = Garment::factory()->create([
        'customer_id' => $customer->id,
        'image_ref' => $garmentRef,
    ]);
    SubjectAnalysisAgent::fake(fn () => throw new RuntimeException('private provider response'));

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('failure.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'provider_error');

    $taskId = $response->json('data.subject_analysis_task_id');

    $this->assertDatabaseHas('ai_tasks', [
        'id' => $taskId,
        'operation' => 'subject_recognition',
        'status' => 'failed',
        'error_code' => 'provider_error',
    ]);
    $this->assertDatabaseHas('subjects', [
        'id' => $response->json('data.subject_id'),
        'status' => 'failed',
    ]);
    $this->assertDatabaseCount('ai_tasks', 1);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id],
            'subject_id' => $response->json('data.subject_id'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '人物主体无效、分析未成功或不属于当前身份，请重新上传。');

    $this->assertDatabaseCount('ai_tasks', 1);
    Queue::assertNotPushed(ProcessVisualTask::class);
});

test('a model timeout leaves a failed subject task and a recorded execution attempt', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out.'));

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('timeout.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'provider_error')
        ->assertDontSee('Operation timed out');

    $taskId = $response->json('data.subject_analysis_task_id');

    $this->assertDatabaseHas('ai_tasks', [
        'id' => $taskId,
        'operation' => 'subject_recognition',
        'status' => 'failed',
        'error_code' => 'provider_error',
    ]);
    $this->assertDatabaseHas('subjects', [
        'id' => $response->json('data.subject_id'),
        'status' => 'failed',
    ]);
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $taskId,
        'attempt_number' => 1,
        'status' => 'failed',
        'error_code' => 'provider_error',
    ]);
});

test('a failed subject can be retried without uploading another photo', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake(fn () => throw new RuntimeException('private provider response'));

    $first = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('retry.png'),
        ])
        ->assertOk();

    SubjectAnalysisAgent::fake([[
        'pose' => 'seated',
        'framing' => 'portrait',
        'background' => 'outdoor',
        'current_clothing' => ['green sweater'],
    ]]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$first->json('data.subject_id')}/retry")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.subject_id', $first->json('data.subject_id'))
        ->assertJsonPath('data.subject_analysis_task_id', $first->json('data.subject_analysis_task_id'));

    $this->assertDatabaseCount('subjects', 1);
    $this->assertDatabaseCount('ai_tasks', 1);
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $first->json('data.subject_analysis_task_id'),
        'attempt_number' => 1,
        'status' => 'failed',
    ]);
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $first->json('data.subject_analysis_task_id'),
        'attempt_number' => 2,
        'status' => 'succeeded',
    ]);
});

test('a subject is not visible across customer or store boundaries', function () {
    Storage::fake('public');
    $owner = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'plain',
        'current_clothing' => [],
    ]]);

    $created = $this->actingAs($owner, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('isolated.png'),
        ])
        ->assertOk();

    $this->actingAs($otherCustomer, 'sanctum')
        ->getJson("/api/customer/subjects/{$created->json('data.subject_id')}")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'active',
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/subjects/{$created->json('data.subject_id')}")
        ->assertOk()
        ->assertJsonPath('ret', 404);
});
