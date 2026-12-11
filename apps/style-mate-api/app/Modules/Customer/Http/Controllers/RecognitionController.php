<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\RecognitionTaskRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\RecognitionTaskIssuer;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class RecognitionController extends Controller
{
    /**
     * 创建个人衣物识别任务。
     *
     * @param  RecognitionTaskRequest  $request  待识别图片引用和识别用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('wardrobe/recognition-tasks', name: 'customer.recognition.store')]
    public function store(RecognitionTaskRequest $request, RecognitionTaskIssuer $tasks): array
    {
        return $tasks->issue($request->user(), null, $request->validated('image_ref'));
    }

    /**
     * 查询个人衣物识别任务及候选标签。
     *
     * @param  int  $taskId  要查询的识别任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('ai-tasks/{taskId}', name: 'customer.recognition.show')]
    public function show(int $taskId, RouteParametersRequest $request, RecognitionTaskIssuer $tasks): array
    {
        $task = $tasks->find($taskId, $request->user(), null);

        return $task === null ? [404, '识别任务不存在。'] : [200, $tasks->present($task)];
    }
}
