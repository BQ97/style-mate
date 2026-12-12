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
        ->assertJsonMissing(['image_ref' => 'generated/try_on/1/private-result.png'])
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
        ->assertJsonMissing(['category' => 'tops']);
});
