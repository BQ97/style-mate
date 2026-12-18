<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\SubjectPhotoRequest;
use App\Http\Requests\Shared\RecognitionTaskRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\CurrentStore;
use App\Support\RecognitionTaskIssuer;
use App\Support\SubjectPhotoIssuer;
use Illuminate\Http\UploadedFile;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class RecognitionController extends Controller
{
    /**
     * 上传并同步分析顾客人物主体。
     */
    #[Post('subjects', name: 'employee.subject.store')]
    public function storeSubject(SubjectPhotoRequest $request, CurrentStore $currentStore, SubjectPhotoIssuer $subjects): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的人物照片。'];
        }

        return $subjects->upload($file, $employee, $storeId);
    }

    #[Get('subjects/{subjectId}', name: 'employee.subject.show')]
    public function showSubject(int $subjectId, BasicRequest $request, CurrentStore $currentStore, SubjectPhotoIssuer $subjects): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $subject = $subjects->find($subjectId, $employee, $storeId);

        return $subject === null
            ? [404, '人物主体不存在。']
            : [200, $subjects->presentPublic($subject)];
    }

    #[Post('subjects/{subjectId}/retry', name: 'employee.subject.retry')]
    public function retrySubject(int $subjectId, BasicRequest $request, CurrentStore $currentStore, SubjectPhotoIssuer $subjects): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $subject = $subjects->find($subjectId, $employee, $storeId);

        return $subject === null ? [404, '人物主体不存在。'] : $subjects->retry($subject);
    }

    /**
     * 创建门店衣物识别任务，结果由员工确认后录入衣橱。
     *
     * @param  RecognitionTaskRequest  $request  待识别图片引用和识别用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('wardrobe/recognition-tasks', name: 'employee.recognition.store')]
    public function store(RecognitionTaskRequest $request, CurrentStore $currentStore, RecognitionTaskIssuer $tasks): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $file = $request->file('file');

        return $file instanceof UploadedFile
            ? $tasks->upload($file, $employee, $storeId)
            : $tasks->issue($employee, $storeId, $request->validated('image_ref'));
    }

    /**
     * 查询衣物识别任务及候选标签。
     *
     * @param  int  $taskId  要查询的识别任务编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}
     */
    #[Get('ai-tasks/{taskId}', name: 'employee.recognition.show')]
    public function show(int $taskId, RouteParametersRequest $request, CurrentStore $currentStore, RecognitionTaskIssuer $tasks): array
    {
        $employee = $request->user();
        $storeId = $currentStore->id($employee);

        if ($storeId === null) {
            return [403, '当前没有可用门店。'];
        }

        $task = $tasks->find($taskId, $employee, $storeId);

        return $task === null ? [404, '识别任务不存在。'] : [200, $tasks->present($task)];
    }
}
