<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\Store;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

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

test('admin task menu filters keep recognition and subject recognition tasks isolated', function () {
    $manager = Manager::factory()->create();
    $recognition = AiTask::factory()->create([
        'task_type' => 'recognition',
        'operation' => 'recognition',
        'input' => ['operation' => 'recognition'],
    ]);
    $subject = AiTask::factory()->create([
        'task_type' => 'recognition',
        'operation' => 'subject_recognition',
        'input' => ['operation' => 'subject_recognition'],
    ]);
    AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'input' => ['operation' => 'try_on'],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=recognition&operation=recognition')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $recognition->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=recognition&operation=subject_recognition')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $subject->id);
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
        'final_prompt' => '识别衣物并返回结构化属性',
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
        'final_prompt' => '重试识别衣物并返回结构化属性',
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
        ->assertJsonPath('data.task.model_calls.0.final_prompt', '识别衣物并返回结构化属性')
        ->assertJsonPath('data.task.model_calls.0.image_references.0', 'private/input.png')
        ->assertJsonPath('data.task.model_calls.0.ai_task_attempt_id', $attemptId)
        ->assertJsonPath('data.task.model_calls.0.step_number', 0)
        ->assertJsonPath('data.task.model_calls.0.response_result.attributes.category', 'tops');
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.model_calls.1.step_number', 2)
        ->assertJsonPath('data.task.model_calls.1.status', 'failed')
        ->assertJsonPath('data.task.model_calls.1.http_status', 429)
        ->assertJsonPath('data.task.model_calls.1.final_prompt', '重试识别衣物并返回结构化属性')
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

test('admin task list exposes creator and store names with batched token and timing summaries', function () {
    $manager = Manager::factory()->create();
    $employee = Employee::factory()->create(['name' => '测试员工']);
    $store = Store::factory()->create(['name' => '测试门店']);
    $task = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id,
        'created_by_customer_id' => null,
        'store_id' => $store->id,
        'task_type' => 'recognition',
        'operation' => 'recognition',
        'input' => ['operation' => 'recognition', 'image_ref' => 'private/garment.png'],
        'created_at' => '2026-12-14 12:00:00',
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        [
            'ai_task_id' => $task->id,
            'ai_task_attempt_id' => $attemptId,
            'step_number' => 0,
            'invocation_id' => 'call-1',
            'operation' => 'recognition',
            'status' => 'succeeded',
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'final_prompt' => '识别衣物',
            'sent_at' => now()->subSeconds(2),
            'completed_at' => now(),
            'input_tokens' => 100,
            'output_tokens' => 20,
            'first_byte_ms' => 100,
            'total_ms' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'ai_task_id' => $task->id,
            'ai_task_attempt_id' => $attemptId,
            'step_number' => 1,
            'invocation_id' => 'call-2',
            'operation' => 'recognition',
            'status' => 'succeeded',
            'provider' => 'deepseek',
            'model' => 'deepseek-flash',
            'final_prompt' => '再次识别衣物',
            'sent_at' => now()->subSeconds(1),
            'completed_at' => now(),
            'input_tokens' => 50,
            'output_tokens' => 10,
            'first_byte_ms' => 80,
            'total_ms' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks')
        ->assertOk()
        ->assertJsonPath('data.data.0.creator_name', '测试员工')
        ->assertJsonPath('data.data.0.store_name', '测试门店')
        ->assertJsonPath('data.data.0.input_tokens', 150)
        ->assertJsonPath('data.data.0.output_tokens', 30)
        ->assertJsonPath('data.data.0.first_byte_ms', 100)
        ->assertJsonPath('data.data.0.total_ms', 1500)
        ->assertJsonPath('data.data.0.output_tps', 20)
        ->assertJsonPath('data.data.0.image_summary.input_image_url', 'private/garment.png');
});

test('admin recognition detail exposes english values with chinese taxonomy labels', function () {
    $manager = Manager::factory()->create();
    $categoryLabel = DB::table('garment_taxonomy_items')
        ->where('type', 'category')->where('code', 'tops')->value('label');
    $seasonLabel = DB::table('garment_taxonomy_items')
        ->where('type', 'season')->where('code', 'spring')->value('label');
    $task = AiTask::factory()->create([
        'task_type' => 'recognition',
        'operation' => 'recognition',
        'status' => 'succeeded',
        'input' => ['operation' => 'recognition', 'image_ref' => 'garments/recognition.png'],
        'result' => [
            'suggested_title' => '藏青色基础款上衣',
            'needs_review' => false,
            'attributes' => [
                'category' => 'tops',
                'color' => 'navy',
                'seasons' => ['spring'],
                'occasions' => [],
            ],
        ],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.business_detail.suggested_title', '藏青色基础款上衣')
        ->assertJsonPath('data.task.business_detail.needs_review', false)
        ->assertJsonPath('data.task.business_detail.attributes.category', 'tops')
        ->assertJsonPath('data.task.business_detail.attributes.category_label', $categoryLabel)
        ->assertJsonPath('data.task.business_detail.attributes.seasons.0', 'spring')
        ->assertJsonPath('data.task.business_detail.attributes.seasons_labels.0', $seasonLabel);
});

test('admin task plan detail and image summary resolve garment images', function () {
    $manager = Manager::factory()->create();
    $garment = Garment::factory()->create([
        'image_ref' => 'garments/plan-top.png',
        'category' => 'tops',
        'subcategory' => 't_shirt',
        'color' => 'navy',
        'seasons' => ['spring'],
        'occasions' => ['casual'],
    ]);
    $task = AiTask::factory()->create([
        'task_type' => 'outfit',
        'operation' => 'plan',
        'status' => 'succeeded',
        'input' => ['operation' => 'plan'],
        'result' => [
            'items' => [[
                'garment_id' => $garment->id,
                'position' => 1,
                'reason' => '适合搭配',
            ]],
            'description' => '简洁方案',
        ],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.image_summary.garment_images.0.garment_id', $garment->id)
        ->assertJsonPath('data.task.image_summary.garment_images.0.garment_image_ref', 'garments/plan-top.png')
        ->assertJsonPath('data.task.image_summary.garment_images.0.garment_image_url', 'garments/plan-top.png')
        ->assertJsonPath('data.task.business_detail.items.0.garment_image_url', 'garments/plan-top.png')
        ->assertJsonPath('data.task.business_detail.items.0.garment_attributes.category', 'tops')
        ->assertJsonPath('data.task.business_detail.items.0.garment_attributes.category_label', DB::table('garment_taxonomy_items')->where('type', 'category')->where('code', 'tops')->value('label'));

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=outfit&operation=plan')
        ->assertOk()
        ->assertJsonPath('data.data.0.image_summary.garment_images.0.garment_id', $garment->id)
        ->assertJsonPath('data.data.0.image_summary.garment_images.0.garment_image_url', 'garments/plan-top.png');
});

test('admin task list works after legacy garment taxonomy columns are removed', function () {
    $manager = Manager::factory()->create();
    expect(Schema::hasColumn('garments', 'category'))->toBeFalse()
        ->and(Schema::hasColumn('garments', 'seasons'))->toBeFalse();
    $garment = Garment::factory()->create([
        'image_ref' => 'garments/stable-taxonomy-top.png',
        'category_id' => taxonomyOptionId('category', 'tops'),
        'subcategory_id' => taxonomyOptionId('subcategory', 'tshirt'),
        'color_id' => taxonomyOptionId('color', 'blue'),
    ]);
    $garment->seasonItems()->attach(taxonomyOptionId('season', 'spring'));
    $garment->occasionItems()->attach(taxonomyOptionId('occasion', 'work'));
    AiTask::factory()->create([
        'task_type' => 'outfit',
        'operation' => 'plan',
        'status' => 'succeeded',
        'input' => ['operation' => 'plan'],
        'result' => [
            'items' => [['garment_id' => $garment->id, 'position' => 1, 'reason' => '适合搭配']],
            'description' => '简洁方案',
            'plan_gender' => 'male',
        ],
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=outfit&operation=plan')
        ->assertOk()
        ->assertJsonPath('data.data.0.image_summary.garment_images.0.garment_id', $garment->id)
        ->assertJsonPath('data.data.0.image_summary.garment_images.0.garment_image_ref', 'garments/stable-taxonomy-top.png');
});

test('admin task list returns the actual processed visual input', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => [
            'operation' => 'try_on',
            'subject_image_ref' => 'subjects/person.png',
            'image_refs' => ['garments/top.png'],
        ],
        'result' => ['image_ref' => 'generated/try-on/result.png'],
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'provider' => 'openai',
        'model' => 'gpt-image',
        'started_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $processedRef = 'ai-diagnostics/'.$task->id.'/current/composite.png';
    Storage::disk('public')->put($processedRef, 'png');
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'invocation_id' => 'processed-list-call',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'processed_image_count' => 1,
        'processed_attachment_references' => json_encode([$processedRef]),
        'processed_attachment_status' => 'available',
        'input_mode' => 'composite',
        'sent_at' => now()->subSeconds(1),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=try_on')
        ->assertOk()
        ->assertJsonPath('data.data.0.image_summary.input_photo_refs.0', $processedRef)
        ->assertJsonPath('data.data.0.image_summary.processed_attachment_status', 'available')
        ->assertJsonPath('data.data.0.image_summary.output_image_url', 'generated/try-on/result.png');
});

test('admin task visual detail restores subject first for an older generated image call', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => [
            'operation' => 'try_on',
            'person_image_ref' => 'subjects/person.png',
            'image_refs' => ['garments/top.png'],
        ],
        'result' => ['image_ref' => 'generated/try-on/result.png'],
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'invocation_id' => 'visual-call',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'provider' => 'openai',
        'model' => 'gpt-image',
        'final_prompt' => '生成虚拟试穿图片',
        'image_references' => json_encode(['garments/top.png', 'subjects/person.png']),
        'processed_image_count' => 1,
        'input_mode' => 'composite',
        'sent_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'response_result' => json_encode([
            'image_count' => 1,
            'images' => [['mime' => 'image/png']],
        ]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.model_calls.0.result.image_status', 'saved')
        ->assertJsonPath('data.task.model_calls.0.result.output_image_ref', 'generated/try-on/result.png')
        ->assertJsonPath('data.task.model_calls.0.result.output_image_url', 'generated/try-on/result.png')
        ->assertJsonPath('data.task.model_calls.0.image_references.0', 'subjects/person.png')
        ->assertJsonPath('data.task.model_calls.0.image_references.1', 'garments/top.png')
        ->assertJsonPath('data.task.model_calls.0.image_urls.0', 'subjects/person.png')
        ->assertJsonPath('data.task.model_calls.0.processed_image_count', 1)
        ->assertJsonPath('data.task.model_calls.0.processed_attachment_references', null)
        ->assertJsonPath('data.task.model_calls.0.processed_attachment_status', 'composite_preview_unavailable')
        ->assertJsonPath('data.task.business_detail.output_image_url', 'generated/try-on/result.png');
});

test('scheduled attachment pruning preserves concurrent and referenced files', function () {
    Storage::fake('public');
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subMinute(),
        'completed_at' => now(),
        'created_at' => now()->subMinute(),
        'updated_at' => now(),
    ]);

    Storage::disk('public')->put('ai-diagnostics/'.$task->id.'/old/orphan.png', 'old orphan');
    touch(
        Storage::disk('public')->path('ai-diagnostics/'.$task->id.'/old/orphan.png'),
        now()->subHours(2)->getTimestamp(),
    );
    Storage::disk('public')->put('ai-diagnostics/'.$task->id.'/current/recent.png', 'recent orphan');
    Storage::disk('public')->put('ai-diagnostics/'.$task->id.'/current/referenced.png', 'referenced');

    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'operation' => 'try_on',
        'status' => 'succeeded',
        'invocation_id' => 'prune-test-call',
        'processed_attachment_references' => json_encode(['ai-diagnostics/'.$task->id.'/current/referenced.png']),
        'processed_attachment_status' => 'available',
        'sent_at' => now(),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('ai:prune-attachment-files')->assertExitCode(0);

    Storage::disk('public')->assertMissing('ai-diagnostics/'.$task->id.'/old/orphan.png');
    Storage::disk('public')->assertExists('ai-diagnostics/'.$task->id.'/current/referenced.png');
    Storage::disk('public')->assertExists('ai-diagnostics/'.$task->id.'/current/recent.png');
});

test('admin task detail reports missing processed attachments as file_missing', function () {
    Storage::fake('public');
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'person_image_ref' => 'subjects/person.png'],
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'created_at' => now()->subSeconds(2),
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'operation' => 'try_on',
        'status' => 'succeeded',
        'invocation_id' => 'missing-attachment-call',
        'processed_image_count' => 1,
        'processed_attachment_references' => json_encode(['ai-diagnostics/missing.png']),
        'processed_attachment_status' => 'available',
        'sent_at' => now()->subSeconds(2),
        'completed_at' => now(),
        'created_at' => now()->subSeconds(2),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.model_calls.0.processed_attachment_references', null)
        ->assertJsonPath('data.task.model_calls.0.processed_attachment_urls', null)
        ->assertJsonPath('data.task.model_calls.0.processed_attachment_status', 'file_missing');
});

test('admin task list returns null token sums when model calls have no token data', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subSeconds(1),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $attemptId,
        'invocation_id' => 'no-token-call',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'sent_at' => now()->subSeconds(1),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks')
        ->assertOk()
        ->assertJsonPath('data.data.0.input_tokens', null)
        ->assertJsonPath('data.data.0.output_tokens', null)
        ->assertJsonPath('data.data.0.output_tps', null);
});

test('admin task processing and failed status filters use effective stale state in sql pagination', function () {
    $manager = Manager::factory()->create();
    $active = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'task_type' => 'recognition',
    ]);
    $stale = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'task_type' => 'recognition',
    ]);
    $staleAt = now()->subMinutes(30);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $stale->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $stale->id,
        'ai_task_attempt_id' => $attemptId,
        'invocation_id' => 'stale-filter-call',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=processing')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $active->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=failed')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $stale->id);
});

test('admin task stale history is ignored after a newer valid retry starts', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'task_type' => 'recognition',
    ]);
    $staleAt = now()->subMinutes(30);
    $oldAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $oldAttemptId,
        'invocation_id' => 'old-stale-call',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);

    $newAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 2,
        'status' => 'processing',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $newAttemptId,
        'invocation_id' => 'new-valid-call',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=processing')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $task->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=failed')
        ->assertOk()
        ->assertJsonPath('data.total', 0);
});

test('admin task new attempt without model call is not failed by old stale call', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'task_type' => 'recognition',
    ]);
    $staleAt = now()->subMinutes(30);
    $oldAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $task->id,
        'ai_task_attempt_id' => $oldAttemptId,
        'invocation_id' => 'old-call-before-retry',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => $staleAt,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);
    DB::table('ai_task_attempts')->insert([
        'ai_task_id' => $task->id,
        'attempt_number' => 2,
        'status' => 'processing',
        'started_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=processing')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $task->id);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=failed')
        ->assertOk()
        ->assertJsonPath('data.total', 0);

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.status', 'processing');
});

test('admin task visual detail does not duplicate final image across multiple successful calls', function () {
    $manager = Manager::factory()->create();
    $task = AiTask::factory()->create([
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on', 'person_image_ref' => 'subjects/person.png', 'image_refs' => ['garments/top.png']],
        'result' => ['image_ref' => 'generated/try-on/final.png'],
    ]);
    $attemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $task->id,
        'attempt_number' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subSeconds(4),
        'completed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    foreach ([1, 2] as $step) {
        DB::table('ai_model_calls')->insert([
            'ai_task_id' => $task->id,
            'ai_task_attempt_id' => $attemptId,
            'step_number' => $step,
            'invocation_id' => 'visual-call-'.$step,
            'operation' => 'try_on',
            'status' => 'succeeded',
            'provider' => 'openai',
            'model' => 'gpt-image',
            'final_prompt' => '生成虚拟试穿图片',
            'sent_at' => now()->subSeconds(4 - $step),
            'completed_at' => now(),
            'response_result' => json_encode(['image_count' => 1, 'images' => [['mime' => 'image/png']]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.task.model_calls.0.output_image_ref', null)
        ->assertJsonPath('data.task.model_calls.1.output_image_ref', null);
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

test('admin task status filters stay consistent with stale retries', function () {
    $manager = Manager::factory()->create();
    $this->travelTo('2026-12-14 12:00:00');

    $staleTask = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'input' => ['operation' => 'recognition'],
    ]);
    $staleAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $staleTask->id,
        'attempt_number' => 1,
        'status' => 'processing',
        'started_at' => now()->subMinutes(30),
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(30),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $staleTask->id,
        'ai_task_attempt_id' => $staleAttemptId,
        'step_number' => 1,
        'invocation_id' => 'stale-retry-call',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => now()->subMinutes(30),
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(30),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=failed')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $staleTask->id)
        ->assertJsonPath('data.data.0.status', 'failed')
        ->assertJsonPath('data.data.0.error_code', 'process_interrupted');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=processing')
        ->assertOk()
        ->assertJsonPath('data.total', 0);

    $retryTask = AiTask::factory()->create([
        'status' => 'processing',
        'operation' => 'recognition',
        'input' => ['operation' => 'recognition'],
    ]);
    $oldAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $retryTask->id,
        'attempt_number' => 1,
        'status' => 'failed',
        'started_at' => now()->subMinutes(30),
        'completed_at' => now()->subMinutes(29),
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(29),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $retryTask->id,
        'ai_task_attempt_id' => $oldAttemptId,
        'step_number' => 1,
        'invocation_id' => 'old-failed-call',
        'operation' => 'recognition',
        'status' => 'failed',
        'sent_at' => now()->subMinutes(30),
        'completed_at' => now()->subMinutes(29),
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(29),
    ]);
    $retryAttemptId = DB::table('ai_task_attempts')->insertGetId([
        'ai_task_id' => $retryTask->id,
        'attempt_number' => 2,
        'status' => 'processing',
        'started_at' => now()->subMinute(),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    DB::table('ai_model_calls')->insert([
        'ai_task_id' => $retryTask->id,
        'ai_task_attempt_id' => $retryAttemptId,
        'step_number' => 1,
        'invocation_id' => 'new-retry-call',
        'operation' => 'recognition',
        'status' => 'processing',
        'sent_at' => now()->subMinute(),
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=processing')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $retryTask->id)
        ->assertJsonPath('data.data.0.status', 'processing');
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?status=failed')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $staleTask->id);
});
