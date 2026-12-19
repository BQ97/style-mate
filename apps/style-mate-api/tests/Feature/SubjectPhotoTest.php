<?php

use App\Ai\Agents\SubjectAnalysisAgent;
use App\Jobs\ProcessSubjectTask;
use App\Jobs\ProcessVisualTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\Subject;
use App\Support\SubjectPhotoIssuer;
use Illuminate\Contracts\Bus\Dispatcher;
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
        'appearance_gender' => 'female',
    ]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.appearance_gender', 'female')
        ->assertJsonStructure(['data' => ['image_url', 'subject_id', 'subject_analysis_task_id']]);

    $subjectId = $response->json('data.subject_id');
    $taskId = $response->json('data.subject_analysis_task_id');
    expect($response->json('data.task_id'))->toBe($taskId);

    $this->assertDatabaseHas('subjects', [
        'id' => $subjectId,
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'indoor',
        'appearance_gender' => 'female',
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
    expect(AiTask::findOrFail($taskId)->result['appearance_gender'])->toBe('female');
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/ai-tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.subject_id', $subjectId)
        ->assertJsonPath('data.status', 'succeeded');
    $this->actingAs($customer, 'sanctum')->getJson("/api/customer/subjects/{$subjectId}")
        ->assertOk()->assertJsonPath('data.appearance_gender', 'female');
    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => null,
    ]);
    expect($this->app['db']->table('ai_tasks')->where('task_type', 'try_on')->count())->toBe(0);
});

test('a customer can replace the default subject when uploading a profile photo', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $existingSubject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('existing-person.png')),
    ]);
    $customer->update(['default_subject_id' => $existingSubject->id]);
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'indoor',
        'current_clothing' => ['blue shirt', 'black trousers'],
        'appearance_gender' => 'female',
    ]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('replacement-person.png'),
            'apply_as_default_subject' => 'true',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    $subjectId = $response->json('data.subject_id');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $subjectId,
    ]);
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $response->json('data.subject_analysis_task_id'),
        'input->apply_as_default_subject' => true,
    ]);
});

test('a customer upload rejects an invalid default subject marker', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
            'apply_as_default_subject' => 'not-a-boolean',
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '应用为默认主体选项格式不正确。');

    $this->assertDatabaseCount('subjects', 0);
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
        'appearance_gender' => 'male',
    ]]);

    $this->actingAs($employee, 'sanctum')
        ->post('/api/employee/subjects', [
            'file' => UploadedFile::fake()->image('employee-person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.appearance_gender', 'male');

    $this->assertDatabaseHas('subjects', [
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'succeeded',
    ]);
});

test('an invalid appearance gender is rejected without storing a candidate', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'indoor',
        'current_clothing' => [],
        'appearance_gender' => 'other',
    ]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', ['file' => UploadedFile::fake()->image('person.png')])
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_model_output')
        ->assertJsonPath('data.appearance_gender', null);

    $this->assertDatabaseHas('subjects', [
        'id' => $response->json('data.subject_id'),
        'status' => 'failed',
        'appearance_gender' => null,
    ]);
});

test('a historical subject without an appearance candidate remains readable', function () {
    $customer = Customer::factory()->create();
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'status' => 'succeeded',
        'operation' => 'subject_recognition',
    ]);
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'subject_analysis_task_id' => $task->id,
    ]);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/subjects/{$subject->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.appearance_gender', null);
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
        ->assertJsonPath('data.status', 'pending');

    $taskId = $response->json('data.subject_analysis_task_id');
    (new ProcessSubjectTask($taskId))->handle(app(SubjectPhotoIssuer::class));

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/ai-tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'provider_error');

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
    Queue::assertPushed(ProcessSubjectTask::class, 1);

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

test('subject upload rejects queue settings without storing a half-finished subject', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.retry_after', 60);

    $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 503);

    $this->assertDatabaseCount('subjects', 0);
    $this->assertDatabaseCount('ai_tasks', 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('subject queue failure response includes identifiers for tracking and retry', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'plain',
        'current_clothing' => [],
        'appearance_gender' => 'unknown',
    ]]);

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue unavailable'));
    app()->instance(Dispatcher::class, $dispatcher);

    $response = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 503)
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'queue_error');

    expect($response->json('data.task_id'))->toBeInt()
        ->and($response->json('data.subject_id'))->toBeInt();
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $response->json('data.task_id'),
        'operation' => 'subject_recognition',
        'status' => 'failed',
        'error_code' => 'queue_error',
    ]);
    $this->assertDatabaseHas('subjects', [
        'id' => $response->json('data.subject_id'),
        'status' => 'failed',
    ]);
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
        'appearance_gender' => 'unknown',
    ]]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$first->json('data.subject_id')}/retry")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.appearance_gender', 'unknown')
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
        'appearance_gender' => 'unknown',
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

test('a customer can confirm a replacement default only after its successful try-on', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $existingSubject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('existing-subject.png')),
    ]);
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('replacement-subject.png')),
    ]);
    $customer->update(['default_subject_id' => $existingSubject->id]);
    $resultRef = storeTestImage(UploadedFile::fake()->image('try-on-result.png'));

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/subjects/default')
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.subject_id', $existingSubject->id);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subject->id}/default", ['expected_default_subject_id' => $existingSubject->id])
        ->assertOk()
        ->assertJsonPath('ret', 422)
        ->assertJsonPath('msg', '人物主体尚未完成成功试穿，不能设为默认主体。');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $existingSubject->id,
    ]);

    AiTask::factory()->create([
        'created_by_employee_id' => null,
        'created_by_customer_id' => $customer->id,
        'store_id' => null,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'subject_id' => $subject->id],
        'result' => ['image_ref' => $resultRef],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subject->id}/default", ['expected_default_subject_id' => $existingSubject->id])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.subject_id', $subject->id);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $subject->id,
    ]);

    $customer->refresh();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/subjects/default')
        ->assertOk()
        ->assertJsonPath('data.subject_id', $subject->id);
});

test('a customer can explicitly bind a first subject by confirming a null default', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('subject.png')),
    ]);
    $resultRef = storeTestImage(UploadedFile::fake()->image('result.png'));
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'store_id' => null,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'subject_id' => $subject->id],
        'result' => ['image_ref' => $resultRef],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subject->id}/default", [
            'expected_default_subject_id' => null,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.subject_id', $subject->id);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $subject->id,
    ]);
});

test('a customer can bind a successfully analyzed profile subject without a try-on task', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('profile-subject.png'));
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'recognition',
        'operation' => 'subject_recognition',
        'status' => 'succeeded',
        'input' => ['operation' => 'subject_recognition'],
        'result' => ['pose' => 'standing'],
    ]);
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => $imageRef,
        'subject_analysis_task_id' => $task->id,
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subject->id}/profile-default", [
            'expected_default_subject_id' => null,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.subject_id', $subject->id)
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.image_url', $imageRef);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $subject->id,
    ]);
    $this->assertDatabaseCount('ai_tasks', 1);
});

test('a failed profile subject analysis cannot replace the default and a stale request conflicts', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $current = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('current-subject.png')),
    ]);
    $customer->update(['default_subject_id' => $current->id]);
    $failedTask = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'recognition',
        'operation' => 'subject_recognition',
        'status' => 'failed',
        'input' => ['operation' => 'subject_recognition'],
    ]);
    $failedSubject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'failed',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('failed-subject.png')),
        'subject_analysis_task_id' => $failedTask->id,
    ]);
    $successfulTask = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'recognition',
        'operation' => 'subject_recognition',
        'status' => 'succeeded',
        'input' => ['operation' => 'subject_recognition'],
        'result' => ['pose' => 'standing'],
    ]);
    $staleSubject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('stale-subject.png')),
        'subject_analysis_task_id' => $successfulTask->id,
    ]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$failedSubject->id}/profile-default", [
            'expected_default_subject_id' => $current->id,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $current->id,
    ]);

    $otherCustomer = Customer::factory()->create();
    $this->actingAs($otherCustomer, 'sanctum')
        ->postJson("/api/customer/subjects/{$staleSubject->id}/profile-default", [
            'expected_default_subject_id' => null,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 404);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$staleSubject->id}/profile-default", [
            'expected_default_subject_id' => null,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 409);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $current->id,
    ]);
});

test('retrying a pending subject task does not enqueue duplicate analysis', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'plain',
        'current_clothing' => [],
        'appearance_gender' => 'unknown',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->post('/api/customer/subjects', [
            'file' => UploadedFile::fake()->image('person.png'),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    $subjectId = $created->json('data.subject_id');

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subjectId}/retry")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$subjectId}/retry")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    Queue::assertPushed(ProcessSubjectTask::class, 1);
});

test('a stale default subject confirmation does not overwrite another device choice', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $first = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('first.png')),
    ]);
    $replacement = Subject::factory()->create([
        'customer_id' => $customer->id,
        'status' => 'succeeded',
        'image_ref' => storeTestImage(UploadedFile::fake()->image('replacement.png')),
    ]);
    $customer->update(['default_subject_id' => $first->id]);
    $resultRef = storeTestImage(UploadedFile::fake()->image('result.png'));
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'store_id' => null,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'subject_id' => $replacement->id],
        'result' => ['image_ref' => $resultRef],
    ]);

    $customer->update(['default_subject_id' => $replacement->id]);

    $this->actingAs($customer, 'sanctum')
        ->postJson("/api/customer/subjects/{$replacement->id}/default", ['expected_default_subject_id' => $first->id])
        ->assertOk()
        ->assertJsonPath('ret', 409)
        ->assertJsonPath('msg', '默认主体已在其他设备或页面更改，请刷新后重试。');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'default_subject_id' => $replacement->id,
    ]);
});
