<?php

use App\Ai\Agents\OutfitPlanAgent;
use App\Ai\Tools\ListAvailableGarments;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Store;
use App\Models\StoreMembership;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Ai\Tools\Request;

uses(LazilyRefreshDatabase::class);

test('the outfit agent exposes a task-scoped garment lookup tool', function () {
    $tools = (new OutfitPlanAgent(42))->tools();

    expect($tools)->toHaveCount(1)
        ->and($tools[0])->toBeInstanceOf(ListAvailableGarments::class)
        ->and($tools[0]->taskId)->toBe(42);
});

test('the lookup returns only current authorized task candidates', function () {
    $customer = Customer::factory()->create();
    $allowed = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'blue', 'price' => 30]);
    $excluded = Garment::factory()->create(['customer_id' => $customer->id, 'color' => 'red']);
    $tooExpensive = Garment::factory()->create(['customer_id' => $customer->id, 'price' => 80]);
    $deleted = Garment::factory()->create(['customer_id' => $customer->id]);
    $otherCustomer = Garment::factory()->create();
    $task = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id,
        'task_type' => 'outfit',
        'input' => [
            'operation' => 'plan', 'source' => 'personal_wardrobe', 'occasion' => 'work',
            'candidate_ids' => [$allowed->id, $excluded->id, $tooExpensive->id, $deleted->id, $otherCustomer->id],
            'excluded_colors' => ['red'], 'budget_max' => 50,
        ],
    ]);
    $deleted->delete();
    Garment::factory()->create(['customer_id' => $customer->id]);

    $items = json_decode((new ListAvailableGarments($task->id))->handle(new Request), true, flags: JSON_THROW_ON_ERROR);

    expect($items)->toHaveCount(1)
        ->and($items[0]['衣物编号'])->toBe($allowed->id)
        ->and($items[0]['颜色'])->toBe('blue');
});

test('the lookup stops exposing store garments after membership is revoked', function () {
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    $membership = StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id]);
    $unavailable = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'source' => 'store_product', 'sale_status' => 'unavailable']);
    $otherStore = Garment::factory()->create(['store_id' => Store::factory(), 'customer_id' => null]);
    $task = AiTask::factory()->create([
        'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id,
        'store_id' => $store->id,
        'task_type' => 'outfit',
        'input' => ['operation' => 'plan', 'source' => 'store_wardrobe', 'occasion' => 'work', 'candidate_ids' => [$garment->id, $unavailable->id, $otherStore->id]],
    ]);
    $tool = new ListAvailableGarments($task->id);

    $items = json_decode($tool->handle(new Request), true, flags: JSON_THROW_ON_ERROR);

    expect($items)->toHaveCount(1)
        ->and($items[0]['衣物编号'])->toBe($garment->id);

    $membership->update(['status' => 'removed']);

    expect($tool->handle(new Request))->toBe('当前任务没有可用衣物。');
});
