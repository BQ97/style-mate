<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\RecognitionTaskRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class RecognitionController extends Controller
{
    /**
     * 创建门店衣物识别任务，结果由员工确认后录入衣橱。
     *
     * @param  RecognitionTaskRequest  $request  待识别图片引用和识别用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('wardrobe/recognition-tasks', name: 'employee.recognition.store')]
    public function store(RecognitionTaskRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验当前门店和素材引用，异步运行结构化衣物识别智能体。
        return $this->notImplemented();
    }

    /**
     * 查询衣物识别任务及候选标签。
     *
     * @param  int  $taskId  要查询的识别任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('ai-tasks/{taskId}', name: 'employee.recognition.show')]
    public function show(int $taskId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验任务创建者和门店归属后返回状态、字段候选值及置信度。
        return $this->notImplemented();
    }
}
