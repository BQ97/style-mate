<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Http\Requests\Shared\TryOnTaskIndexRequest;
use App\Http\Requests\Shared\TryOnTaskRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\VisualTaskIssuer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class TryOnController extends Controller
{
    /**
     * 创建当前消费者的虚拟试穿任务。
     *
     * @param  TryOnTaskRequest  $request  方案编号或衣物编号，以及本人照片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('try-on/tasks', name: 'customer.try-on.store')]
    public function store(TryOnTaskRequest $request, VisualTaskIssuer $visuals): array
    {
        return $visuals->tryOn($request->user(), null, $request->validated());
    }

    /**
     * 查询当前消费者创建的试穿任务历史。
     *
     * @param  TryOnTaskIndexRequest  $request  分页和方案筛选参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('try-on/tasks', name: 'customer.try-on.index')]
    public function index(TryOnTaskIndexRequest $request, VisualTaskIssuer $visuals): array
    {
        return [200, $visuals->page($request->user(), null, $request->validated())];
    }

    /**
     * 查询当前消费者试穿任务及结果。
     *
     * @param  int  $taskId  要查询的试穿任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('try-on/tasks/{taskId}', name: 'customer.try-on.show')]
    public function show(int $taskId, RouteParametersRequest $request, VisualTaskIssuer $visuals): array
    {
        $task = $visuals->find($taskId, $request->user(), null, 'try_on');

        return $task === null ? [404, '试穿任务不存在。'] : [200, $visuals->present($task)];
    }

    /**
     * 记录消费者拒绝本次试穿的默认主体换绑提示。
     *
     * @param  int  $taskId  试穿任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, binding_status: string}}
     */
    #[Post('try-on/tasks/{taskId}/dismiss-binding', name: 'customer.try-on.dismiss-binding')]
    public function dismissBinding(int $taskId, RouteParametersRequest $request, VisualTaskIssuer $visuals): array
    {
        return $visuals->dismissBinding($request->user(), $taskId);
    }

    /**
     * 删除当前消费者自己的试穿任务或结果。
     *
     * @param  int  $taskId  要取消或删除的试穿任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, deleted: bool}}
     */
    #[Delete('try-on/tasks/{taskId}', name: 'customer.try-on.destroy')]
    public function destroy(int $taskId, RouteParametersRequest $request, VisualTaskIssuer $visuals): array
    {
        $task = $visuals->find($taskId, $request->user(), null, 'try_on');

        if ($task === null) {
            return [404, '试穿任务不存在。'];
        }

        Gate::authorize('delete', $task);

        return $visuals->delete($task);
    }
}
