<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Manager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('admin task diagnostics expose status and errors without private photos or generated image refs', function () {
    $manager = Manager::factory()->create();
    $customer = Customer::factory()->create();
    $task = AiTask::factory()->create([
        'created_by_employee_id' => null, 'created_by_customer_id' => $customer->id,
        'task_type' => 'try_on', 'status' => 'failed',
        'input' => ['operation' => 'try_on', 'person_image_ref' => 'private-person'],
        'result' => ['image_ref' => 'generated/try_on/1/private-result.png'],
        'error_code' => 'provider_error', 'error_message' => '生成失败',
    ]);

    $this->actingAs($customer, 'sanctum')->getJson('/api/admin/ai-tasks')
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($manager, 'sanctum')->getJson('/api/admin/ai-tasks?task_type=try_on&status=failed')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.error_code', 'provider_error')
        ->assertJsonMissing(['person_image_ref' => 'private-person']);
    $this->actingAs($manager, 'sanctum')->getJson("/api/admin/ai-tasks/{$task->id}")
        ->assertOk()->assertJsonPath('data.task.creator.id', $customer->id)
        ->assertJsonMissing(['image_ref' => 'generated/try_on/1/private-result.png']);
});
