<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AiTaskIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\AiTask;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use App\Support\AiTaskDiagnostics;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class AiTaskController extends Controller
{
    /**
     * 分页查询 AI 任务，并支持按门店、状态和类型筛选。
     *
     * @param  AiTaskIndexRequest  $request  分页参数及 AI 任务筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('ai-tasks', name: 'admin.ai-task.index')]
    public function index(AiTaskIndexRequest $request, AiTaskDiagnostics $diagnostics): array
    {
        return [200, $diagnostics->page($request->validated())];
    }

    /**
     * 查询 AI 任务详情及诊断信息。
     *
     * @param  int  $taskId  要查询的 AI 任务编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task: array<string, mixed>}}
     */
    #[Get('ai-tasks/{taskId}', name: 'admin.ai-task.show')]
    public function show(int $taskId, RouteParametersRequest $request, AiTaskDiagnostics $diagnostics): array
    {
        $task = AiTask::query()->with(['createdByEmployee:id,name,nickname', 'createdByCustomer:id,name,nickname'])
            ->find($taskId);

        if ($task !== null) {
            Gate::authorize('view', $task);
        }

        return $task === null ? [404, '任务不存在。'] : [200, ['task' => $diagnostics->present($task)]];
    }
}
