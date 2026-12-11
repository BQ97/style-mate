<?php

namespace App\Ai\Agents;

use App\Ai\Tools\ListAvailableGarments;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

class OutfitPlanAgent implements Agent, HasStructuredOutput, HasTools
{
    use Promptable;

    public function __construct(public int $taskId) {}

    /**
     * 只根据当前任务的真实候选衣物生成方案。
     */
    public function instructions(): string
    {
        return '先调用可用衣物查询工具，取得当前任务仍有效的衣物编号和属性。只能从工具返回的衣物中选择，绝不能编造编号；没有可用衣物时不要编造方案。选择最多四件不同衣物，按穿着顺序排列。遵守排除颜色和整体预算，分别说明每件衣物的搭配理由及整体方案。理由与说明均使用中文，仅返回约定的结构化结果。';
    }

    /**
     * @return iterable<ListAvailableGarments>
     */
    public function tools(): iterable
    {
        return [new ListAvailableGarments($this->taskId)];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object(fn (JsonSchema $schema): array => [
                'garment_id' => $schema->integer()->required(),
                'position' => $schema->integer()->min(1)->max(4)->required(),
                'reason' => $schema->string()->required(),
            ]))->required(),
            'description' => $schema->string()->required(),
        ];
    }
}
