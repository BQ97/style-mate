<?php

use App\Ai\Agents\OutfitPlanAgent;
use App\Jobs\ProcessOutfitPlanTask;
use App\Models\Customer;
use App\Models\CustomerStylePreference;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Prompts\AgentPrompt;

uses(LazilyRefreshDatabase::class);

test('an employee queues an outfit task only for current store candidates', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id]);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'source' => 'store_wardrobe', 'occasion' => 'work', 'garment_ids' => [$garment->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.is_simulated', false);

    Queue::assertPushed(ProcessOutfitPlanTask::class, 1);
    $this->assertDatabaseHas('ai_tasks', [
        'id' => $created->json('data.task_id'),
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'task_type' => 'outfit',
        'status' => 'pending',
    ]);
});

test('an employee cannot use an outfit candidate from a different store', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id]);
    $otherGarment = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory()]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'source' => 'store_wardrobe', 'occasion' => 'work', 'garment_ids' => [$otherGarment->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
});

test('an outfit task rejects fabricated garment IDs returned by the agent', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);
    OutfitPlanAgent::fake([[
        'items' => [['garment_id' => $garment->id + 999, 'position' => 1, 'reason' => 'Looks good']],
        'description' => 'A simple look',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$garment->id],
        ])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_model_output')
        ->assertJsonPath('data.result', null);

    OutfitPlanAgent::assertPromptedTimes(1);
    $this->assertDatabaseHas('ai_task_attempts', [
        'ai_task_id' => $created->json('data.task_id'), 'attempt_number' => 1,
        'status' => 'failed', 'error_code' => 'invalid_model_output',
    ]);
    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, '请先查询当前任务的可用衣物')
        && str_contains($prompt->prompt, '"场合":"work"')
        && ! str_contains($prompt->prompt, 'candidates'));
});

test('an outfit task returns only validated items in wearing order', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id]);
    $bottom = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms']);
    OutfitPlanAgent::fake([[
        'items' => [
            ['garment_id' => $bottom->id, 'position' => 2, 'reason' => 'Balanced color'],
            ['garment_id' => $top->id, 'position' => 1, 'reason' => 'Simple base'],
        ],
        'description' => 'Casual office look',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$top->id, $bottom->id],
        ])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.items.0.garment_id', $top->id)
        ->assertJsonPath('data.result.items.1.garment_id', $bottom->id);
});

test('an outfit task rejects a result when a candidate is deleted during model processing', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);
    OutfitPlanAgent::fake(function () use ($garment): array {
        $garment->delete();

        return [
            'items' => [['garment_id' => $garment->id, 'position' => 1, 'reason' => 'Looks good']],
            'description' => 'A simple look',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$garment->id],
        ])->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'source_unavailable')
        ->assertJsonPath('data.result', null);
});

test('an outfit task uses the AI SDK default provider and model', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);
    OutfitPlanAgent::fake([[
        'items' => [['garment_id' => $garment->id, 'position' => 1, 'reason' => '适合通勤']],
        'description' => '通勤穿搭',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$garment->id],
        ])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->name() === 'deepseek'
        && $prompt->model === 'deepseek-flash');
});

test('saved customer budget and avoided colors constrain the candidate set and final combination', function () {
    $customer = Customer::factory()->create();
    CustomerStylePreference::factory()->create([
        'customer_id' => $customer->id, 'budget_max' => 50, 'avoided_colors' => ['red'],
    ]);
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'blue', 'price' => 35]);
    $bottom = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'green', 'price' => 35]);
    $avoided = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'red', 'price' => 10]);
    OutfitPlanAgent::fake([[
        'items' => [
            ['garment_id' => $top->id, 'position' => 1, 'reason' => 'Base'],
            ['garment_id' => $bottom->id, 'position' => 2, 'reason' => 'Pair'],
        ],
        'description' => 'A two-piece look',
    ]]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$avoided->id],
    ])->assertOk()->assertJsonPath('ret', 422);
    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'source' => 'personal_wardrobe', 'occasion' => 'work', 'garment_ids' => [$top->id, $bottom->id],
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()->assertJsonPath('data.error_code', 'budget_exceeded');
});
