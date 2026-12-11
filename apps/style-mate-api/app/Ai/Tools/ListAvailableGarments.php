<?php

namespace App\Ai\Tools;

use App\Models\AiTask;
use App\Models\Garment;
use App\Support\CurrentStore;
use App\Support\OutfitPlanIssuer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListAvailableGarments implements Tool
{
    public function __construct(public int $taskId) {}

    /**
     * 说明查询范围。
     */
    public function description(): Stringable|string
    {
        return '查询当前穿搭任务中仍存在且有权使用的衣物编号、分类、颜色、季节、场合和价格。生成方案前必须调用此工具，只能使用返回的编号。';
    }

    /**
     * 重新查询当前任务的有效候选衣物。
     */
    public function handle(Request $request): Stringable|string
    {
        $task = AiTask::query()->find($this->taskId);

        if (
            $task === null || $task->task_type !== 'outfit' || ($task->input['operation'] ?? null) !== 'plan'
            || ! in_array($task->status, ['pending', 'processing'], true)
        ) {
            return '当前任务没有可用衣物。';
        }

        $actor = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

        if (
            $actor === null || $actor->status !== 'active'
            || ($task->created_by_employee_id !== null && app(CurrentStore::class)->id($actor) !== $task->store_id)
        ) {
            return '当前任务没有可用衣物。';
        }

        $candidateIds = $task->input['candidate_ids'] ?? [];
        $garments = app(OutfitPlanIssuer::class)->candidates($actor, $task->store_id, $task->input)
            ->whereIn('id', $candidateIds);

        if ($garments->isEmpty()) {
            return '当前任务没有可用衣物。';
        }

        return json_encode($garments->map(fn (Garment $garment): array => [
            '衣物编号' => $garment->id,
            '分类' => $garment->category,
            '细分类' => $garment->subcategory,
            '颜色' => $garment->color,
            '图案' => $garment->pattern,
            '季节' => $garment->seasons,
            '场合' => $garment->occasions,
            '价格' => $garment->price,
        ])->values()->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * 查询范围由当前任务决定，无需模型提供参数。
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
