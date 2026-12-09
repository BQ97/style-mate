<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\PaginatedRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Http\Requests\Shared\TryOnTaskRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('customer')]
#[Middleware('auth:sanctum')]
class TryOnController extends Controller
{
    /**
     * 创建当前消费者的模拟虚拟试穿任务。
     *
     * @param  TryOnTaskRequest  $request  个人衣物编号和人物图片引用。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: bool}}
     */
    #[Post('try-on/tasks', name: 'customer.try-on.store')]
    public function store(TryOnTaskRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验衣物归属及模拟素材，创建仅当前消费者可访问的任务。
        return $this->notImplemented();
    }

    /**
     * 查询当前消费者创建的试穿任务历史。
     *
     * @param  PaginatedRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('try-on/tasks', name: 'customer.try-on.index')]
    public function index(PaginatedRequest $request): array
    {
        $param = $request->validated();

        // TODO: 仅分页查询当前消费者创建的试穿任务。
        return $this->notImplemented();
    }

    /**
     * 查询当前消费者试穿任务及结果。
     *
     * @param  int  $taskId  要查询的试穿任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('try-on/tasks/{taskId}', name: 'customer.try-on.show')]
    public function show(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验任务创建者为当前消费者后返回任务状态和结果。
        return $this->notImplemented();
    }

    /**
     * 删除当前消费者自己的试穿任务或结果。
     *
     * @param  int  $taskId  要取消或删除的试穿任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, deleted: bool}}
     */
    #[Delete('try-on/tasks/{taskId}', name: 'customer.try-on.destroy')]
    public function destroy(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验任务所有权并按规则删除任务和结果引用。
        return $this->notImplemented();
    }
}
