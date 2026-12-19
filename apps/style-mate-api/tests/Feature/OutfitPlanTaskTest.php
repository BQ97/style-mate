<?php

use App\Ai\Agents\AnchoredOutfitPlanAgent;
use App\Ai\Agents\OutfitPlanAgent;
use App\Jobs\ProcessOutfitPlanTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\CustomerStylePreference;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Support\CurrentStore;
use App\Support\OutfitPlanIssuer;
use App\Support\OutfitStore;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Prompts\AgentPrompt;

uses(LazilyRefreshDatabase::class);

/**
 * @return list<string>
 */
function outfitCandidateKeysFromPrompt(string|AgentPrompt $prompt): array
{
    $promptText = $prompt instanceof AgentPrompt
        ? $prompt->agent->instructions().$prompt->prompt
        : $prompt;
    preg_match_all('/candidate_[a-f0-9-]{36}/', $promptText, $matches);

    return array_values(array_unique($matches[0]));
}

test('an outfit plan rejects a pictureless candidate', function () {
    Queue::fake();
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => null]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe',
            'occasion_id' => taxonomyOptionId('occasion', 'work'),
            'garment_ids' => [$garment->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
});

test('an employee queues an outfit task only for current store candidates', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'category' => 'bottoms', 'created_by_employee_id' => $employee->id, 'image_ref' => 'private/test-pants.png']);

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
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

test('an outfit task snapshot keeps creation-time option codes beside option ids', function () {
    Queue::fake();
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-top.png']);
    $bottom = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-bottom.png']);
    $occasionId = taxonomyOptionId('occasion', 'work');
    $seasonIds = [taxonomyOptionId('season', 'summer'), taxonomyOptionId('season', 'spring')];
    $preferredColorIds = [taxonomyOptionId('color', 'blue'), taxonomyOptionId('color', 'red')];
    $excludedColorIds = [taxonomyOptionId('color', 'red')];

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male',
            'source' => 'personal_wardrobe',
            'occasion_id' => $occasionId,
            'season_ids' => $seasonIds,
            'preferred_color_ids' => $preferredColorIds,
            'excluded_color_ids' => $excludedColorIds,
            'garment_ids' => [$top->id, $bottom->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $input = AiTask::query()->findOrFail($created->json('data.task_id'))->input;

    expect($input['occasion_id'])->toBe($occasionId)
        ->and($input['occasion'])->toBe('work')
        ->and($input['season_ids'])->toBe($seasonIds)
        ->and($input['seasons'])->toBe(['summer', 'spring'])
        ->and($input['preferred_color_ids'])->toBe($preferredColorIds)
        ->and($input['preferred_colors'])->toBe(['blue', 'red'])
        ->and($input['excluded_color_ids'])->toBe($excludedColorIds)
        ->and($input['excluded_colors'])->toBe(['red']);
});

test('an employee cannot use an outfit candidate from a different store', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id]);
    $otherGarment = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'created_by_employee_id' => Employee::factory()]);

    $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$otherGarment->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
});

test('an outfit task rejects a candidate key not included in the agent input', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    OutfitPlanAgent::fake([[
        'items' => [['candidate_key' => 'candidate_not_in_this_call', 'position' => 1, 'reason' => 'Looks good']],
        'description' => 'A simple look',
        'summary' => '简洁日常搭配',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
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
    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), '不得编造候选键')
        && str_contains($prompt->agent->instructions(), '"场合":"通勤"')
        && ! str_contains($prompt->agent->instructions(), 'candidate-'.$garment->id)
        && ! str_contains($prompt->agent->instructions(), 'garment_id')
        && count(outfitCandidateKeysFromPrompt($prompt)) === 2);
});

test('an anchored pants outfit uses its own agent and saves a complete outfit', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake(function (string $prompt): array {
        [$pantsKey, $topKey] = outfitCandidateKeysFromPrompt($prompt);

        return ['items' => [
            ['candidate_key' => $topKey, 'position' => 1, 'reason' => '上衣'],
            ['candidate_key' => $pantsKey, 'position' => 2, 'reason' => '裤子'],
        ], 'description' => '完整搭配', 'summary' => '日常搭配'];
    });

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $pants->id], 'anchor_garment_id' => $pants->id,
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.items.1.garment_id', $pants->id);
    AnchoredOutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), '指定单品候选键'));
    OutfitPlanAgent::assertNeverPrompted();
});

test('an anchored outfit without selected garment ids saves the anchor and replays one task', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $pantsKey] = outfitCandidateKeysFromPrompt($prompt);

        return ['items' => [
            ['candidate_key' => $topKey, 'position' => 1, 'reason' => '上衣'],
            ['candidate_key' => $pantsKey, 'position' => 2, 'reason' => '裤子'],
        ], 'description' => '完整搭配', 'summary' => '日常搭配'];
    });
    $input = [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'anchor_garment_id' => $top->id, 'idempotency_key' => 'anchor-action-194',
    ];

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()->assertJsonPath('ret', 200);
    $taskId = $created->json('data.task_id');
    $result = $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$taskId)
        ->assertOk()->assertJsonPath('data.status', 'succeeded');
    $outfitId = $result->json('data.outfit_id');

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfits/'.$outfitId)
        ->assertOk()->assertJsonPath('data.outfit.origin', 'ai_selected')
        ->assertJsonPath('data.items.0.garment_id', $top->id)
        ->assertJsonPath('data.items.1.garment_id', $pants->id);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()->assertJsonPath('data.task_id', $taskId);
    AnchoredOutfitPlanAgent::assertPromptedTimes(1);
    $this->assertDatabaseCount('ai_tasks', 1);
    $this->assertDatabaseCount('outfits', 1);
});

test('an anchored outfit rejects noncontiguous model positions without saving an outfit', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $pantsKey] = outfitCandidateKeysFromPrompt($prompt);

        return ['items' => [
            ['candidate_key' => $topKey, 'position' => 1, 'reason' => '上衣'],
            ['candidate_key' => $pantsKey, 'position' => 3, 'reason' => '裤子'],
        ], 'description' => '完整搭配', 'summary' => '日常搭配'];
    });

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'anchor_garment_id' => $top->id,
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error_code', 'invalid_model_output')
        ->assertJsonPath('data.outfit_id', null);
    $this->assertDatabaseCount('outfits', 0);
});

test('an anchored task fails when its anchor loses its image before execution', function () {
    Queue::fake();
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'anchor_garment_id' => $top->id,
    ])->assertOk()->assertJsonPath('ret', 200);
    $top->update(['image_ref' => null]);
    (new ProcessOutfitPlanTask($created->json('data.task_id')))->handle(
        app(OutfitPlanIssuer::class), app(CurrentStore::class), app(OutfitStore::class),
    );

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error_code', 'source_unavailable')
        ->assertJsonPath('data.outfit_id', null);
    Queue::assertPushed(ProcessOutfitPlanTask::class, 1);
    $this->assertDatabaseCount('outfits', 0);
});

test('an anchored top outfit saves a complete outfit', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $pantsKey] = outfitCandidateKeysFromPrompt($prompt);

        return ['items' => [
            ['candidate_key' => $topKey, 'position' => 1, 'reason' => '上衣'],
            ['candidate_key' => $pantsKey, 'position' => 2, 'reason' => '裤子'],
        ], 'description' => '完整搭配', 'summary' => '日常搭配'];
    });

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $pants->id], 'anchor_garment_id' => $top->id,
    ])->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.result.items.0.garment_id', $top->id);
});

test('an anchored outfit rejects a response omitting the top anchor', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $otherTop = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/other-top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake(function (string $prompt): array {
        $keys = outfitCandidateKeysFromPrompt($prompt);

        return ['items' => [
            ['candidate_key' => $keys[1], 'position' => 1, 'reason' => '上衣'],
            ['candidate_key' => $keys[2], 'position' => 2, 'reason' => '裤子'],
        ], 'description' => '完整搭配', 'summary' => '日常搭配'];
    });

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $otherTop->id, $pants->id], 'anchor_garment_id' => $top->id,
    ])->assertOk()->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error_code', 'invalid_model_output');
});

test('an anchored outfit rejects an unauthorized anchor and insufficient companions', function () {
    Queue::fake();
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $otherTop = Garment::factory()->create(['customer_id' => $other->id, 'image_ref' => 'private/other.png']);
    $input = ['plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work')];

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        ...$input, 'garment_ids' => [$top->id], 'anchor_garment_id' => $top->id,
    ])->assertJsonPath('ret', 422);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        ...$input, 'garment_ids' => [$top->id], 'anchor_garment_id' => $otherTop->id,
    ])->assertJsonPath('ret', 422);
    Queue::assertNothingPushed();
});

test('an employee cannot anchor a garment from another store or an unsupported category', function () {
    Queue::fake();
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'image_ref' => 'private/top.png']);
    Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'category' => 'bottoms', 'image_ref' => 'private/pants.png',
    ]);
    $dress = Garment::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'category' => 'dresses', 'gender' => 'female', 'image_ref' => 'private/dress.png',
    ]);
    $foreignTop = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null, 'image_ref' => 'private/foreign.png']);
    $input = ['source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work')];

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', [
        ...$input, 'plan_gender' => 'male', 'anchor_garment_id' => $foreignTop->id,
    ])->assertOk()->assertJsonPath('ret', 422);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', [
        ...$input, 'plan_gender' => 'female', 'anchor_garment_id' => $dress->id,
    ])->assertOk()->assertJsonPath('ret', 422);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('ai_tasks', 0);
    $this->assertDatabaseCount('outfits', 0);
});

test('an anchored outfit rejects a fabricated candidate key', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/top.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/pants.png']);
    AnchoredOutfitPlanAgent::fake([['items' => [
        ['candidate_key' => 'candidate_fabricated', 'position' => 1, 'reason' => '上衣'],
    ], 'description' => '完整搭配', 'summary' => '日常搭配']]);

    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $pants->id], 'anchor_garment_id' => $top->id,
    ])->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error_code', 'invalid_model_output');
});

test('an outfit task rejects database ID fields returned instead of a call-local candidate key', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    OutfitPlanAgent::fake([[
        'items' => [['garment_id' => $garment->id, 'position' => 1, 'reason' => 'Looks good']],
        'description' => 'A simple look',
        'summary' => '简洁日常搭配',
    ]]);

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
        ])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'invalid_model_output');
});

test('an outfit task returns only validated items in wearing order', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-top.png']);
    $bottom = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-bottom.png']);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => 'Balanced color'],
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => 'Simple base'],
            ],
            'description' => 'Casual office look',
            'summary' => '轻松通勤搭配',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$top->id, $bottom->id],
        ])
        ->assertOk();

    $result = $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk();

    $result
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.result.items.0.garment_id', $top->id)
        ->assertJsonPath('data.result.items.1.garment_id', $bottom->id);
    OutfitPlanAgent::assertPromptedTimes(1);
});

test('an outfit task rejects a result when a candidate is deleted during model processing', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    OutfitPlanAgent::fake(function (string $prompt) use ($garment): array {
        $garment->delete();
        [$topKey, $pantsKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => 'Looks good'],
                ['candidate_key' => $pantsKey, 'position' => 2, 'reason' => 'Looks good'],
            ],
            'description' => 'A simple look',
            'summary' => '简洁日常搭配',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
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
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $pantsKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => '适合通勤'],
                ['candidate_key' => $pantsKey, 'position' => 2, 'reason' => '适合通勤'],
            ],
            'description' => '通勤穿搭',
            'summary' => '清爽通勤搭配',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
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
        'customer_id' => $customer->id,
        'occasions' => ['work'],
        'styles' => ['minimal'],
        'preferred_colors' => ['blue'],
        'avoided_colors' => ['red'],
        'seasons' => ['winter'],
        'size_preferences' => ['M'],
        'budget_max' => 50,
    ]);
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'blue', 'price' => 35, 'size' => 'M', 'image_ref' => 'private/test-top.png']);
    $bottom = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'color' => 'green', 'price' => 35, 'image_ref' => 'private/test-bottom.png']);
    $avoided = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'red', 'price' => 10, 'image_ref' => 'private/test-avoided.png']);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => 'Base'],
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => 'Pair'],
            ],
            'description' => 'A two-piece look',
            'summary' => '简约两件套',
        ];
    });

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$avoided->id],
    ])->assertOk()->assertJsonPath('ret', 422);
    $created = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$top->id, $bottom->id],
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()->assertJsonPath('data.error_code', 'budget_exceeded');

    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), '"常见场合":["通勤"]')
        && str_contains($prompt->agent->instructions(), '"风格":["minimal"]')
        && str_contains($prompt->agent->instructions(), '"季节":["冬季"]')
        && str_contains($prompt->agent->instructions(), '"尺码偏好":["M"]')
        && str_contains($prompt->agent->instructions(), '"预算上限":"50.00"')
        && str_contains($prompt->agent->instructions(), '"尺码":"M"'));
});

test('outfit planning includes every authorized candidate instead of a fixed first-page subset', function () {
    $customer = Customer::factory()->create();

    foreach (range(1, 21) as $index) {
        Garment::factory()->create([
            'customer_id' => $customer->id,
            'category' => $index % 2 === 1 ? 'tops' : 'bottoms',
            'subcategory' => $index % 2 === 1 ? 'candidate '.$index : 'pants',
            'image_ref' => 'private/test-candidate-'.$index.'.png',
        ]);
    }

    OutfitPlanAgent::fake(function (string $prompt): array {
        $candidateKeys = outfitCandidateKeysFromPrompt($prompt);

        expect($candidateKeys)->toHaveCount(21)
            ->and(count(array_unique($candidateKeys)))->toBe(21);

        return [
            'items' => [
                ['candidate_key' => $candidateKeys[0], 'position' => 1, 'reason' => 'Selected from full set'],
                ['candidate_key' => $candidateKeys[1], 'position' => 2, 'reason' => 'Selected from full set'],
            ],
            'description' => 'A plan',
            'summary' => '简洁穿搭',
        ];
    });

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe',
            'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded');

    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => count(outfitCandidateKeysFromPrompt($prompt)) === 21);
});

test('outfit candidate keys change for each model invocation', function () {
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'image_ref' => 'private/test-pants.png']);
    $candidateKeySets = [];
    OutfitPlanAgent::fake(function (string $prompt) use (&$candidateKeySets): array {
        $candidateKeySets[] = outfitCandidateKeysFromPrompt($prompt);

        $keys = $candidateKeySets[array_key_last($candidateKeySets)];

        return [
            'items' => [
                ['candidate_key' => $keys[0], 'position' => 1, 'reason' => 'A plan'],
                ['candidate_key' => $keys[1], 'position' => 2, 'reason' => 'A plan'],
            ],
            'description' => 'A plan',
            'summary' => '简洁穿搭',
        ];
    });

    foreach ([1, 2] as $_) {
        $created = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/customer/outfit-generations', [
                'plan_gender' => 'male', 'source' => 'personal_wardrobe',
                'occasion_id' => taxonomyOptionId('occasion', 'work'),
                'garment_ids' => [$garment->id, $pants->id],
            ])
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded');
    }

    expect($candidateKeySets)->toHaveCount(2)
        ->and($candidateKeySets[0][0])->not->toBe($candidateKeySets[1][0]);
});

test('outfit task fails explicitly when the complete candidate set exceeds prompt capacity', function () {
    $customer = Customer::factory()->create();

    foreach (range(1, 120) as $index) {
        Garment::factory()->create([
            'customer_id' => $customer->id,
            'category' => $index % 2 === 1 ? 'tops' : 'bottoms',
            'subcategory' => $index % 2 === 1 ? str_repeat('s', 100) : 'pants',
            'pattern' => str_repeat((string) ($index % 10), 100),
            'image_ref' => 'private/test-large-candidate-'.$index.'.png',
        ]);
    }

    OutfitPlanAgent::fake();
    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [
            'plan_gender' => 'male', 'source' => 'personal_wardrobe',
            'occasion_id' => taxonomyOptionId('occasion', 'work'),
        ])
        ->assertOk();

    $this->actingAs($customer, 'sanctum')
        ->getJson('/api/customer/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_code', 'candidate_set_too_large');

    OutfitPlanAgent::assertPromptedTimes(0);
});

test('a successful customer outfit plan is saved with snapshots and idempotent replays', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'title' => '浅蓝衬衫', 'image_ref' => 'garments/plan-top.png']);
    $bottom = Garment::factory()->create([
        'customer_id' => $customer->id,
        'title' => '深色长裤',
        'category' => 'bottoms',
        'image_ref' => 'garments/plan-bottom.png',
    ]);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => '清爽基础上衣'],
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => '简洁下装'],
            ],
            'description' => '适合日常通勤的完整搭配。',
            'summary' => '清爽通勤搭配',
        ];
    });
    $input = [
        'plan_gender' => 'male',
        'source' => 'personal_wardrobe',
        'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $bottom->id],
        'idempotency_key' => 'customer-action-170-001',
    ];

    $created = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()
        ->assertJsonPath('ret', 200);
    $taskId = $created->json('data.task_id');

    $task = $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/outfit-generations/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.summary', '清爽通勤搭配')
        ->assertJsonPath('data.result.summary', '清爽通勤搭配');
    $outfitId = $task->json('data.outfit_id');
    expect($outfitId)->toBeInt();

    $this->assertDatabaseHas('outfits', [
        'id' => $outfitId,
        'customer_id' => $customer->id,
        'status' => 'saved',
        'summary' => '清爽通勤搭配',
        'origin' => 'ai_selected',
        'description' => '适合日常通勤的完整搭配。',
    ]);
    $this->assertDatabaseCount('outfit_items', 2);
    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('data.outfit.id', $outfitId)
        ->assertJsonPath('data.outfit.summary', '清爽通勤搭配')
        ->assertJsonPath('data.outfit.origin', 'ai_selected')
        ->assertJsonPath('data.items.0.item_snapshot.title', '浅蓝衬衫')
        ->assertJsonPath('data.items.1.item_snapshot.title', '深色长裤')
        ->assertJsonPath('data.items.0.item_snapshot.reason', '清爽基础上衣');

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()
        ->assertJsonPath('data.task_id', $taskId);
    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', [...$input, 'style' => 'formal'])
        ->assertOk()
        ->assertJsonPath('ret', 409);

    OutfitPlanAgent::assertPromptedTimes(1);
    $this->assertDatabaseCount('ai_tasks', 1);
    $this->assertDatabaseCount('outfits', 1);
});

test('a later identical customer generation without an idempotency key creates a fresh outfit', function () {
    $customer = Customer::factory()->create();
    $top = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'garments/repeat-top.png']);
    $bottom = Garment::factory()->create([
        'customer_id' => $customer->id,
        'category' => 'bottoms',
        'image_ref' => 'garments/repeat-bottom.png',
    ]);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => '基础上衣'],
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => '日常下装'],
            ],
            'description' => '简单日常搭配。',
            'summary' => '简单日常搭配',
        ];
    });
    $input = [
        'plan_gender' => 'male',
        'source' => 'personal_wardrobe',
        'occasion_id' => taxonomyOptionId('occasion', 'work'),
        'garment_ids' => [$top->id, $bottom->id],
    ];

    $firstTask = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()
        ->json('data.task_id');
    $secondTask = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/outfit-generations', $input)
        ->assertOk()
        ->json('data.task_id');

    expect($secondTask)->not->toBe($firstTask);
    $this->assertDatabaseCount('outfits', 2);
});

test('a successful employee outfit plan is saved as a draft with its snapshots and ID', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'active',
    ]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $top = Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'image_ref' => 'garments/employee-top.png',
    ]);
    $bottom = Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'category' => 'bottoms',
        'image_ref' => 'garments/employee-bottom.png',
    ]);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => '员工方案上衣'],
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => '员工方案下装'],
            ],
            'description' => '适合门店服务的完整搭配。',
            'summary' => '门店通勤搭配',
        ];
    });

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'plan_gender' => 'male',
            'source' => 'store_wardrobe',
            'occasion_id' => taxonomyOptionId('occasion', 'work'),
            'garment_ids' => [$top->id, $bottom->id],
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200);
    $task = $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.summary', '门店通勤搭配');
    $outfitId = $task->json('data.outfit_id');

    expect($outfitId)->toBeInt();
    $this->assertDatabaseHas('outfits', [
        'id' => $outfitId,
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'status' => 'draft',
        'summary' => '门店通勤搭配',
    ]);
    $this->assertDatabaseCount('outfit_items', 2);
    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/outfits/{$outfitId}")
        ->assertOk()
        ->assertJsonPath('data.outfit.summary', '门店通勤搭配');
});

test('an employee one-click plan uses current store garments with unset attributes', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create([
        'employee_id' => $employee->id,
        'store_id' => $store->id,
        'status' => 'active',
    ]);
    StoreSubscription::factory()->create(['store_id' => $store->id]);
    $top = Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'category' => 'tops',
        'subcategory' => null,
        'gender' => null,
        'top_role' => null,
        'image_ref' => 'garments/store-top.png',
    ]);
    $pants = Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'category' => 'bottoms',
        'subcategory' => null,
        'gender' => null,
        'top_role' => null,
        'image_ref' => 'garments/store-pants.png',
    ]);
    Garment::factory()->create([
        'store_id' => $store->id,
        'customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'category' => 'tops',
        'gender' => 'female',
        'top_role' => 'base',
        'image_ref' => 'garments/store-female-top.png',
    ]);
    OutfitPlanAgent::fake(function (string $prompt): array {
        [$topKey, $bottomKey] = outfitCandidateKeysFromPrompt($prompt);

        return [
            'items' => [
                ['candidate_key' => $topKey, 'position' => 1, 'reason' => '门店上衣'],
                ['candidate_key' => $bottomKey, 'position' => 2, 'reason' => '门店裤装'],
            ],
            'description' => '根据当前门店衣物生成的一键搭配。',
            'summary' => '门店一键搭配',
        ];
    });

    $created = $this->actingAs($employee, 'sanctum')
        ->postJson('/api/employee/outfit-generations', [
            'plan_gender' => 'male',
            'source' => 'store_wardrobe',
            'occasion_id' => taxonomyOptionId('occasion', 'daily'),
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending');

    $task = AiTask::query()->findOrFail($created->json('data.task_id'));
    expect($task->input['candidate_ids'])->toBe([$top->id, $pants->id]);

    $result = $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/outfit-generations/'.$created->json('data.task_id'))
        ->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.summary', '门店一键搭配')
        ->assertJsonPath('data.result.items.0.garment_id', $top->id)
        ->assertJsonPath('data.result.items.1.garment_id', $pants->id);
    $outfitId = $result->json('data.outfit_id');
    $this->assertDatabaseHas('outfits', ['id' => $outfitId, 'origin' => 'ai_wardrobe', 'summary' => '门店一键搭配']);

    $this->actingAs($employee, 'sanctum')
        ->postJson("/api/employee/outfits/{$outfitId}/save", [])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.outfit_id', $outfitId)
        ->assertJsonPath('data.status', 'saved');
});

test('outfit results are ordered, paginated and visible only to their creator', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
        'status' => 'saved',
    ]);
    $firstResult = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'outfit_id' => $outfit->id,
        'task_type' => 'outfit',
        'operation' => 'mannequin_render',
        'status' => 'succeeded',
        'input' => ['operation' => 'mannequin_render'],
        'result' => ['image_ref' => 'generated/mannequin.png'],
    ]);
    $secondResult = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'outfit_id' => $outfit->id,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'pending',
        'input' => ['operation' => 'try_on'],
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $otherCustomer->id,
        'outfit_id' => $outfit->id,
        'task_type' => 'try_on',
        'operation' => 'try_on',
        'status' => 'succeeded',
        'input' => ['operation' => 'try_on'],
        'result' => ['image_ref' => 'generated/foreign.png'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/outfits/{$outfit->id}/results?per_page=1&current_page=2")
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.current_page', 2)
        ->assertJsonPath('data.data.0.task_id', $secondResult->id)
        ->assertJsonPath('data.data.0.operation', 'try_on')
        ->assertJsonPath('data.data.0.status', 'pending')
        ->assertJsonPath('data.data.0.image_ref', null)
        ->assertJsonPath('data.data.0.position', 2);

    $this->actingAs($otherCustomer, 'sanctum')
        ->getJson("/api/customer/outfits/{$outfit->id}/results?per_page=20")
        ->assertOk()
        ->assertJsonPath('ret', 404);

    expect($firstResult->id)->toBeLessThan($secondResult->id);
});
