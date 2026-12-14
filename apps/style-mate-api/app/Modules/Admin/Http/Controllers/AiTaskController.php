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
use Illuminate\Support\Facades\DB;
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
        $task = AiTask::query()->find($taskId);

        if ($task !== null) {
            Gate::authorize('view', $task);
            DB::table('admin_audit_logs')->insert([
                'manager_id' => $request->user()->id,
                'action' => 'ai_task.view_detail',
                'subject_type' => 'ai_task',
                'subject_id' => (string) $task->id,
                'old_values' => null,
                'new_values' => json_encode(['viewed' => true], JSON_THROW_ON_ERROR),
                'request_id' => $request->header('X-Request-ID'),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        }

        return $task === null ? [404, '任务不存在。'] : [200, ['task' => $diagnostics->presentDetail($task)]];
    }
}
