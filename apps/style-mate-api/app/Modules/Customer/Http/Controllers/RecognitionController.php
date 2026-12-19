<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SetProfileDefaultSubjectRequest;
use App\Http\Requests\Shared\RecognitionTaskRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Http\Requests\Shared\SubjectPhotoRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\RecognitionTaskIssuer;
use App\Support\SubjectPhotoIssuer;
use Illuminate\Http\UploadedFile;

#[RouteGroup('customer')]
#[Middleware(['auth:sanctum', 'customer'])]
class RecognitionController extends Controller
{
    #[Post('subjects', name: 'customer.subject.store')]
    public function storeSubject(SubjectPhotoRequest $request, SubjectPhotoIssuer $subjects): array
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return [422, '请选择要上传的人物照片。'];
        }

        return $subjects->upload(
            $file,
            $request->user(),
            null,
            applyAsDefaultSubject: $request->boolean('apply_as_default_subject'),
        );
    }

    #[Get('subjects/{subjectId}', name: 'customer.subject.show')]
    public function showSubject(int $subjectId, RouteParametersRequest $request, SubjectPhotoIssuer $subjects): array
    {
        $customer = $request->user();
        $subject = $subjects->find($subjectId, $customer, null);

        return $subject === null
            ? [404, '人物主体不存在。']
            : [200, $subjects->presentPublic($subject)];
    }

    #[Post('subjects/{subjectId}/retry', name: 'customer.subject.retry')]
    public function retrySubject(int $subjectId, RouteParametersRequest $request, SubjectPhotoIssuer $subjects): array
    {
        $customer = $request->user();
        $subject = $subjects->find($subjectId, $customer, null);

        return $subject === null ? [404, '人物主体不存在。'] : $subjects->retry($subject);
    }

    #[Get('subjects/default', name: 'customer.subject.default')]
    public function defaultSubject(RouteParametersRequest $request, SubjectPhotoIssuer $subjects): array
    {
        return $subjects->defaultFor($request->user());
    }

    #[Post('subjects/{subjectId}/default', name: 'customer.subject.set-default')]
    public function setDefaultSubject(int $subjectId, RouteParametersRequest $request, SubjectPhotoIssuer $subjects): array
    {
        $customer = $request->user();
        $subject = $subjects->find($subjectId, $customer, null);
        $validated = $request->validate([
            'expected_default_subject_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);

        return $subject === null
            ? [404, '人物主体不存在。']
            : $subjects->setDefault(
                $customer,
                $subject,
                $validated['expected_default_subject_id'],
            );
    }

    #[Post('subjects/{subjectId}/profile-default', name: 'customer.subject.set-profile-default')]
    public function setProfileDefaultSubject(
        int $subjectId,
        SetProfileDefaultSubjectRequest $request,
        SubjectPhotoIssuer $subjects,
    ): array {
        return $subjects->setProfileDefault(
            $request->user(),
            $subjectId,
            $request->validated('expected_default_subject_id'),
        );
    }

    /**
     * 创建个人衣物识别任务。
     *
     * @param  RecognitionTaskRequest  $request  待识别图片引用和识别用途。
     * @return array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}
     */
    #[Post('wardrobe/recognition-tasks', name: 'customer.recognition.store')]
    public function store(RecognitionTaskRequest $request, RecognitionTaskIssuer $tasks): array
    {
        $file = $request->file('file');

        return $file instanceof UploadedFile
            ? $tasks->upload($file, $request->user(), null)
            : $tasks->issue($request->user(), null, $request->validated('image_ref'));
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
