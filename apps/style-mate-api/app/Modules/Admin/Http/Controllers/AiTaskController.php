<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AiTaskIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class AiTaskController extends Controller
{
    /**
     * 分页查询 AI 任务，并支持按门店、状态和类型筛选。
     *
     * @param  AiTaskIndexRequest  $request  分页参数及 AI 任务筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('ai-tasks', name: 'admin.ai-task.index')]
    public function index(AiTaskIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 分页查询 AI 任务并附带状态和发起者摘要。
        return $this->notImplemented();
    }

    /**
     * 查询 AI 任务详情及诊断信息。
     *
     * @param  int  $taskId  要查询的 AI 任务编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task: array<string, mixed>}}
     */
    #[Get('ai-tasks/{taskId}', name: 'admin.ai-task.show')]
    public function show(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 返回任务诊断信息，并限制敏感输入和结果字段。
        return $this->notImplemented();
    }
}
