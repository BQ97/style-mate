<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Manager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

test('admin task diagnostics expose status and errors without private photos or generated image refs', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $task = AiTask::factory()->create([
        'created_by_employee_id' => null, 'created_by_customer_id' => $customer->id,
        'task_type' => 'try_on', 'status' => 'failed',
        'input' => ['operation' => 'try_on', 'person_image_ref' => 'private-person'],
        'result' => ['image_ref' => 'generated/try_on/1/private-result.png'],
        'error_code' => 'provider_error', 'error_message' => 'private-provider-error: private-person',
    ]);

    $this->actingAs($customer, 'sanctum')->getJson('/api/admin/ai-tasks')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=try_on&status=failed')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.error_code', 'provider_error')
        ->assertJsonPath('data.data.0.error_message', 'AI 服务暂时不可用。')
        ->assertJsonMissingPath('data.data.0.creator.name')
        ->assertJsonMissing(['person_image_ref' => 'private-person'])
        ->assertDontSee('private-provider-error');
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.creator.id', $customer->id)
        ->assertJsonMissingPath('data.task.creator.name')
        ->assertJsonPath('data.task.business_detail.image_ref', 'generated/try_on/1/private-result.png')
        ->assertDontSee('private-provider-error');
});

test('admin can filter tasks by operation creator and creation dates', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit',
        'input' => ['operation' => 'plan'], 'created_at' => '2026-10-10 23:59:59',
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit',
        'input' => ['operation' => 'mannequin_render'], 'created_at' => '2026-10-10 12:00:00',
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $other->id, 'task_type' => 'outfit',
        'input' => ['operation' => 'plan'], 'created_at' => '2026-10-10 12:00:00',
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit',
        'input' => ['operation' => 'plan'], 'created_at' => '2026-10-11 00:00:00',
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'task_type' => 'outfit',
        'input' => ['operation' => 'plan'], 'created_at' => '2026-10-09 23:59:59',
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks?operation=plan&created_by_customer_id={$customer->id}&created_from=2026-10-10&created_to=2026-10-10")
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $task->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?created_from=2026-10-11&created_to=2026-10-10')
        ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '结束日期不能早于开始日期。');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?created_from=bad-date')
        ->assertOk()->assertJsonPath('ret', 422)->assertJsonPath('msg', '开始日期必须使用年-月-日格式。');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?operation=unknown')
        ->assertOk()->assertJsonPath('ret', 422);
});

test('admin task diagnostics do not echo unexpected operation values or failure details', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'failed', 'error_code' => 'legacy_error', 'error_message' => 'private failure detail',
        'input' => ['operation' => 'private operation data'],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.operation', null)
        ->assertJsonPath('data.task.error_code', null)
        ->assertJsonPath('data.task.recorded_attempt_count', 0)
        ->assertJsonPath('data.task.attempts', [])
        ->assertJsonPath('data.task.error_message', '任务执行失败。')
        ->assertDontSee('private operation data')
        ->assertDontSee('private failure detail');
});

test('admin task diagnostics identify unsafe storage without exposing raw errors', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'failed', 'error_code' => 'unsafe_storage', 'error_message' => 'private storage detail',
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.error_code', 'unsafe_storage')
        ->assertJsonPath('data.task.error_message', '私有图片存储配置不安全。')
        ->assertDontSee('private storage detail');
});

test('admin task diagnostics report storage changes without exposing raw errors', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'failed', 'error_code' => 'storage_changed', 'error_message' => 'private storage detail',
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.error_code', 'storage_changed')
        ->assertJsonPath('data.task.error_message', '图片存储配置已变更。')
        ->assertDontSee('private storage detail');
});

test('admin task details expose available attempt metadata without raw task payloads', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'recognition',
        'input' => ['operation' => 'recognition', 'image_ref' => 'private/input.png'],
        'result' => ['attributes' => ['category' => 'tops'], 'image_ref' => 'private/result.png'],
    ]);
    $startedAt = now()->subSeconds(3);

    DB::table('ai_task_attempts')->insert([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'provider' => 'deepseek',
        'model' => 'deepseek-flash',
        'started_at' => $startedAt,
        'completed_at' => now(),
        'input_tokens' => 120,
        'output_tokens' => 35,
        'cost_amount' => '0.125000',
        'cost_currency' => 'USD',
        'created_at' => $startedAt,
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.recorded_attempt_count', 1)
        ->assertJsonPath('data.task.attempts.0.provider', 'deepseek')
        ->assertJsonPath('data.task.attempts.0.model', 'deepseek-flash')
        ->assertJsonPath('data.task.attempts.0.input_tokens', 120)
        ->assertJsonPath('data.task.attempts.0.output_tokens', 35)
        ->assertJsonPath('data.task.attempts.0.cost_amount', 0.125)
        ->assertJsonPath('data.task.attempts.0.cost_currency', 'USD')
        ->assertJsonMissing(['image_ref' => 'private/input.png'])
        ->assertJsonMissing(['image_ref' => 'private/result.png'])
        ->assertJsonPath('data.task.business_detail.attributes.category', 'tops');
});

test('admin task details expose model call diagnostics and record detail access', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'recognition',
        'operation' => 'recognition',
        'status' => 'succeeded',
        'input' => ['operation' => 'recognition', 'image_ref' => 'private/input.png'],
        'result' => ['attributes' => ['category' => 'tops']],
    ]);
    $startedAt = now()->subSeconds(5);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'provider' => 'deepseek',
        'model' => 'deepseek-flash',
        'started_at' => $startedAt,
        'completed_at' => now(),
        'created_at' => $startedAt,
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'invocation_id' => 'test-invocation',
        'operation' => 'recognition',
        'status' => 'succeeded',
        'provider' => 'deepseek',
        'model' => 'deepseek-flash',
        'final_prompt' => 'private prompt',
        'prompt_length' => 14,
        'image_references' => json_encode(['private/input.png']),
        'processed_image_count' => 1,
        'processed_input_bytes' => 1024,
        'processed_dimensions' => json_encode([['width' => 512, 'height' => 512]]),
        'input_mode' => null,
        'inference_parameters' => null,
        'proxy_used' => false,
        'sent_at' => $startedAt,
        'completed_at' => now(),
        'http_status' => 200,
        'trace_id' => 'trace-safe',
        'response_result' => json_encode(['attributes' => ['category' => 'tops']]),
        'input_tokens' => 20,
        'output_tokens' => 8,
        'first_byte_ms' => 120,
        'total_ms' => 900,
        'connect_ms' => 35,
        'tls_ms' => null,
        'created_at' => $startedAt,
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'step_number' => 2,
        'invocation_id' => 'test-invocation',
        'operation' => 'recognition',
        'status' => 'failed',
        'provider' => 'openai',
        'model' => 'gpt-image',
        'final_prompt' => 'retry prompt',
        'prompt_length' => 12,
        'proxy_used' => true,
        'sent_at' => now()->subSeconds(2),
        'http_status' => 429,
        'error_code' => 'provider_error',
        'created_at' => now()->subSeconds(2),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.recorded_model_call_count', 2)
        ->assertJsonPath('data.task.model_calls.0.provider', 'deepseek')
        ->assertJsonPath('data.task.model_calls.0.status', 'succeeded')
        ->assertJsonPath('data.task.model_calls.0.http_status', 200)
        ->assertJsonPath('data.task.model_calls.0.trace_id', 'trace-safe')
        ->assertJsonPath('data.task.model_calls.0.prompt_length', 14)
        ->assertJsonPath('data.task.model_calls.0.processed_image_count', 1)
        ->assertJsonPath('data.task.model_calls.0.first_byte_ms', 120)
        ->assertJsonPath('data.task.model_calls.0.total_ms', 900)
        ->assertJsonPath('data.task.model_calls.0.final_prompt', 'private prompt')
        ->assertJsonPath('data.task.model_calls.0.image_references.0', 'private/input.png')
        ->assertJsonPath('data.task.model_calls.0.ai_task_attempt_id', $attemptId)
        ->assertJsonPath('data.task.model_calls.0.step_number', 0)
        ->assertJsonPath('data.task.model_calls.0.response_result.attributes.category', 'tops');
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.model_calls.1.step_number', 2)
        ->assertJsonPath('data.task.model_calls.1.status', 'failed')
        ->assertJsonPath('data.task.model_calls.1.http_status', 429)
        ->assertJsonPath('data.task.model_calls.1.final_prompt', 'retry prompt')
        ->assertJsonPath('data.task.model_calls.1.provider', 'openai')
        ->assertJsonPath('data.task.model_calls.1.proxy_used', true)
        ->assertJsonPath('data.task.model_calls.1.response_result', null);

    $this->assertDatabaseHas('admin_audit_logs', [
        'manager_id' => $manager->id,
        'action' => 'ai_task.view_detail',
        'subject_type' => 'ai_task',
        'subject_id' => (string) $task->id,
    ]);
});

test('admin task detail identifies stale processing attempts and model calls as interrupted', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'input' => ['operation' => 'recognition', 'image_ref' => 'private/input.png'],
    ]);
    $staleAt = now()->subMinutes(30);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'step_number' => 1,
        'invocation_id' => 'stale-invocation',
        'operation' => 'recognition',
        'status' => 'processing',
        'provider' => 'deepseek',
        'model' => 'deepseek-flash',
        'sent_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    $otherTask = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'plan',
        'input' => ['operation' => 'plan'],
    ]);
    $otherAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $otherTask->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $otherTask->id,
        'ai_task_attempt_id' => $otherAttemptId,
        'step_number' => 1,
        'invocation_id' => 'other-stale-invocation',
        'operation' => 'plan',
        'status' => 'processing',
        'sent_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.status', 'failed')
        ->assertJsonPath('data.task.error_code', 'process_interrupted')
        ->assertJsonPath('data.task.attempts.0.status', 'failed')
        ->assertJsonPath('data.task.attempts.0.error_code', 'process_interrupted')
        ->assertJsonPath('data.task.model_calls.0.status', 'interrupted')
        ->assertJsonPath('data.task.model_calls.0.error_code', 'process_interrupted');

    $this->assertDatabaseHas('ai_task_attempts', [
        'id' => $attemptId,
        'status' => 'processing',
    ]);
    $this->assertDatabaseHas('ai_model_calls', [
        'ai_task_attempt_id' => $attemptId,
        'status' => 'processing',
    ]);
    $this->assertDatabaseHas('ai_task_attempts', [
        'id' => $otherAttemptId,
        'status' => 'processing',
    ]);
    $this->assertDatabaseHas('ai_model_calls', [
        'ai_task_attempt_id' => $otherAttemptId,
        'status' => 'processing',
    ]);
});
