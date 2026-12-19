<?php

namespace App\Support;

use App\Ai\Agents\SubjectAnalysisAgent;
use App\Ai\PromptContract;
use App\Jobs\ProcessSubjectTask;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Subject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

class SubjectPhotoIssuer
{
    public function __construct(
        public PublicImageStore $images,
        public AiQueueGuard $queueGuard,
        public CurrentStore $currentStore,
    ) {}

    /**
     * @return array{0: int, 1: string|array{image_url: string, subject_id: int, subject_analysis_task_id: int, status: string, appearance_gender: string|null, error_code: string|null, error_message: string|null}}
     */
    public function upload(
        UploadedFile $file,
        Employee|Customer $actor,
        ?int $storeId,
        bool $applyAsDefaultSubject = false,
    ): array {
        if (($error = $this->queueGuard->error(60, 'text')) !== null) {
            return [503, $error];
        }

        if ($actor instanceof Customer) {
            $customer = $actor->status === 'active' ? $actor : null;

            if ($customer === null) {
                return [403, '顾客权限不足。'];
            }
        } else {
            $customer = null;
        }

        $path = $this->images->store($file, 'subjects/'.date('Ymd'), md5_file($file->getRealPath()).'.'.$file->getClientOriginalExtension());

        if (! is_string($path)) {
            return [500, '人物照片保存失败。'];
        }

        [$subject, $task] = DB::transaction(function () use ($actor, $storeId, $customer, $path, $applyAsDefaultSubject): array {
            $subject = Subject::query()->create([
                'customer_id' => $customer?->id,
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'store_id' => $storeId,
                'image_ref' => $path,
                'status' => 'pending',
                'current_clothing' => null,
            ]);

            $task = AiTask::query()->create([
                'created_by_employee_id' => $actor instanceof Employee ? $actor->id : null,
                'created_by_customer_id' => $actor instanceof Customer ? $actor->id : null,
                'store_id' => $storeId,
                'task_type' => 'recognition',
                'operation' => 'subject_recognition',
                'status' => 'pending',
                'is_simulated' => false,
                'input' => [
                    'subject_id' => $subject->id,
                    'image_ref' => $path,
                    'apply_as_default_subject' => $applyAsDefaultSubject,
                ],
            ]);

            $subject->update(['subject_analysis_task_id' => $task->id]);

            return [$subject, $task];
        });

        try {
            ProcessSubjectTask::dispatch($task->id);
        } catch (Throwable) {
            $task->update([
                'status' => 'failed',
                'error_code' => 'queue_error',
                'error_message' => '任务队列暂时不可用，请稍后重试。',
            ]);
            $subject->update(['status' => 'failed']);

            return [503, $this->present($subject->refresh(), $task->refresh())];
        }

        return [200, $this->present($subject->refresh(), $task->refresh())];
    }

    public function find(int $subjectId, Employee|Customer $actor, ?int $storeId): ?Subject
    {
        $subject = Subject::query()->whereKey($subjectId);

        if ($actor instanceof Employee) {
            $subject->where('store_id', $storeId)
                ->where('created_by_employee_id', $actor->id)
                ->whereNull('customer_id');
        } else {
            $subject->where('customer_id', $actor->id)
                ->whereNull('store_id')
                ->whereNull('created_by_employee_id');
        }

        $result = $subject->first();

        return $result;
    }

    /**
     * @return array{0: int, 1: string|array{image_url: string, subject_id: int, subject_analysis_task_id: int, status: string, appearance_gender: string|null, error_code: string|null, error_message: string|null}}
     */
    public function retry(Subject $subject): array
    {
        $state = DB::transaction(function () use ($subject): array {
            $lockedSubject = Subject::query()->whereKey($subject->id)->lockForUpdate()->first();
            $task = $lockedSubject?->subjectAnalysisTask()->lockForUpdate()->first();

            if ($lockedSubject === null || $task === null) {
                return ['subject' => $lockedSubject, 'task' => $task, 'dispatch' => false, 'error' => null];
            }

            if ($task->status === 'succeeded' && $lockedSubject->status === 'succeeded') {
                return ['subject' => $lockedSubject, 'task' => $task, 'dispatch' => false, 'error' => null];
            }

            if (in_array($task->status, ['pending', 'processing'], true)) {
                return ['subject' => $lockedSubject, 'task' => $task, 'dispatch' => false, 'error' => null];
            }

            if (($error = $this->queueGuard->error(60, 'text')) !== null) {
                return ['subject' => $lockedSubject, 'task' => $task, 'dispatch' => false, 'error' => $error];
            }

            $lockedSubject->update(['status' => 'pending']);
            $task->update([
                'status' => 'pending',
                'error_code' => null,
                'error_message' => null,
                'result' => null,
            ]);

            return ['subject' => $lockedSubject, 'task' => $task, 'dispatch' => true, 'error' => null];
        });

        if ($state['error'] !== null) {
            return [503, $state['error']];
        }

        if ($state['task'] === null) {
            return [404, '主体分析任务不存在。'];
        }

        if (! $state['dispatch']) {
            return [200, $this->present($state['subject'], $state['task'])];
        }

        try {
            ProcessSubjectTask::dispatch($state['task']->id);
        } catch (Throwable) {
            $state['task']->update([
                'status' => 'failed',
                'error_code' => 'queue_error',
                'error_message' => '任务队列暂时不可用，请稍后重试。',
            ]);
            $state['subject']->update(['status' => 'failed']);

            return [503, $this->present($state['subject']->refresh(), $state['task']->refresh())];
        }

        return [200, $this->present($state['subject']->refresh(), $state['task']->refresh())];
    }

    /**
     * @return array{0: int, 1: string|array{subject_id: int, status: string, image_url: string}}
     */
    public function defaultFor(Customer $customer): array
    {
        $subject = $customer->defaultSubject()->where('status', 'succeeded')->first();

        if ($subject === null) {
            return [200, ['subject_id' => null, 'status' => 'none', 'image_url' => null]];
        }

        return [200, [
            'subject_id' => $subject->id,
            'status' => 'succeeded',
            'image_url' => $subject->image_ref,
        ]];
    }

    /**
     * @return array{0: int, 1: string|array{subject_id: int, status: string, image_url: string}}
     */
    public function setDefault(Customer $customer, Subject $subject, ?int $expectedDefaultSubjectId): array
    {
        $confirmedSubject = DB::transaction(function () use ($customer, $subject, $expectedDefaultSubjectId): Subject|string|null {
            $lockedCustomer = Customer::query()->whereKey($customer->id)->lockForUpdate()->first();
            $lockedSubject = Subject::query()->whereKey($subject->id)
                ->where('customer_id', $customer->id)
                ->whereNull('store_id')
                ->whereNull('created_by_employee_id')
                ->where('status', 'succeeded')
                ->lockForUpdate()
                ->first();

            if ($lockedCustomer === null || $lockedSubject === null) {
                return null;
            }

            if ($lockedCustomer->default_subject_id !== $expectedDefaultSubjectId) {
                return 'conflict';
            }

            $successfulTryOn = AiTask::query()
                ->where('created_by_customer_id', $customer->id)
                ->whereNull('created_by_employee_id')
                ->whereNull('store_id')
                ->where('task_type', 'try_on')
                ->where('input->operation', 'try_on')
                ->where('input->subject_id', $lockedSubject->id)
                ->where('status', 'succeeded')
                ->latest('id')
                ->first(['id', 'result']);
            $resultImageRef = $successfulTryOn?->result['image_ref'] ?? null;

            if (! is_string($resultImageRef) || ! $this->images->exists($resultImageRef)) {
                return null;
            }

            $lockedCustomer->update(['default_subject_id' => $lockedSubject->id]);

            return $lockedSubject;
        });

        if ($confirmedSubject === 'conflict') {
            return [409, '默认主体已在其他设备或页面更改，请刷新后重试。'];
        }

        if ($confirmedSubject === null) {
            return [422, '人物主体尚未完成成功试穿，不能设为默认主体。'];
        }

        return [200, [
            'subject_id' => $confirmedSubject->id,
            'status' => 'succeeded',
            'image_url' => $confirmedSubject->image_ref,
        ]];
    }

    /**
     * Bind an analyzed customer subject directly from the profile photo flow.
     *
     * @return array{0: int, 1: string|array{subject_id: int, status: string, image_url: string}}
     */
    public function setProfileDefault(Customer $customer, int $subjectId, ?int $expectedDefaultSubjectId): array
    {
        $result = DB::transaction(function () use ($customer, $subjectId, $expectedDefaultSubjectId): Subject|string|null {
            $lockedCustomer = Customer::query()->whereKey($customer->id)->lockForUpdate()->first();
            $lockedSubject = Subject::query()->whereKey($subjectId)
                ->where('customer_id', $customer->id)
                ->whereNull('store_id')
                ->whereNull('created_by_employee_id')
                ->lockForUpdate()
                ->first();

            if ($lockedCustomer === null || $lockedSubject === null) {
                return null;
            }

            if ($lockedCustomer->default_subject_id !== $expectedDefaultSubjectId) {
                return 'conflict';
            }

            $analysisSucceeded = $lockedSubject->status === 'succeeded'
                && $lockedSubject->subjectAnalysisTask()->where('status', 'succeeded')->exists();

            if (! $analysisSucceeded || ! $this->images->exists($lockedSubject->image_ref)) {
                return 'analysis_not_ready';
            }

            $lockedCustomer->update(['default_subject_id' => $lockedSubject->id]);

            return $lockedSubject;
        });

        if ($result === 'conflict') {
            return [409, '默认主体已在其他设备或页面更改，请刷新后重试。'];
        }

        if ($result === null) {
            return [404, '人物主体不存在。'];
        }

        if ($result === 'analysis_not_ready') {
            return [422, '人物主体分析尚未成功或照片已失效，暂时不能设为默认主体。'];
        }

        return [200, [
            'subject_id' => $result->id,
            'status' => 'succeeded',
            'image_url' => $result->image_ref,
        ]];
    }

    /**
     * @return array{image_url: string, subject_id: int, subject_analysis_task_id: int, status: string, appearance_gender: string|null, error_code: string|null, error_message: string|null}|array{subject_id: int, status: string}
     */
    public function presentPublic(Subject $subject): array
    {
        $task = $subject->subjectAnalysisTask()->first();

        if ($task === null) {
            return [
                'subject_id' => $subject->id,
                'status' => $subject->status,
            ];
        }

        return $this->present($subject, $task);
    }

    public function analyze(Subject $subject, AiTask $task): void
    {
        app(AiTaskAttemptRecorder::class)->record($task, function () use ($subject, $task): ?AgentResponse {
            $owner = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

            if (
                $owner === null || $owner->status !== 'active'
                || ($task->created_by_employee_id !== null && $this->currentStore->id($owner) !== $task->store_id)
            ) {
                $task->update([
                    'status' => 'failed',
                    'error_code' => 'source_unavailable',
                    'error_message' => '人物照片或访问权限已失效。',
                ]);
                $subject->update(['status' => 'failed']);

                return null;
            }

            $task->update([
                'status' => 'processing',
                'error_code' => null,
                'error_message' => null,
            ]);
            $subject->update(['status' => 'processing']);

            $imageRef = $task->input['image_ref'] ?? null;

            if (! is_string($imageRef) || ! $this->images->exists($imageRef)) {
                $task->update([
                    'status' => 'failed',
                    'error_code' => 'source_unavailable',
                    'error_message' => '人物照片已失效，请重新上传。',
                ]);
                $subject->update(['status' => 'failed']);

                return null;
            }

            try {
                $response = (new SubjectAnalysisAgent)->prompt(
                    PromptContract::subjectAnalysis(),
                    attachments: [ImageAttachment::fromStorage($imageRef, 'public')],
                    timeout: 45,
                );
            } catch (Throwable $exception) {
                $task->update([
                    'status' => 'failed',
                    'error_code' => 'provider_error',
                    'error_message' => '人物主体分析暂时不可用，请稍后重试。',
                ]);
                $subject->update(['status' => 'failed']);

                return null;
            }

            $result = $this->normalizeResult($response->toArray());

            if (! $this->images->exists($imageRef) || $result === null) {
                $task->update([
                    'status' => 'failed',
                    'error_code' => $result === null ? 'invalid_model_output' : 'source_unavailable',
                    'error_message' => $result === null
                        ? '人物主体分析结果无法使用，请重试。'
                        : '人物照片已失效，请重新上传。',
                ]);
                $subject->update(['status' => 'failed']);

                return $response;
            }

            $task->update([
                'status' => 'succeeded',
                'result' => $result,
                'error_code' => null,
                'error_message' => null,
            ]);
            $subject->update([
                'status' => 'succeeded',
                'pose' => $result['pose'],
                'framing' => $result['framing'],
                'background' => $result['background'],
                'current_clothing' => $result['current_clothing'],
                'appearance_gender' => $result['appearance_gender'],
            ]);

            if (
                ($task->input['apply_as_default_subject'] ?? false) === true
                && $task->created_by_customer_id !== null
            ) {
                Customer::query()->whereKey($task->created_by_customer_id)
                    ->where('status', 'active')
                    ->update(['default_subject_id' => $subject->id]);
            }

            return $response;
        });
    }

    /**
     * @return array{image_url: string, subject_id: int, task_id: int, subject_analysis_task_id: int, status: string, appearance_gender: string|null, error_code: string|null, error_message: string|null}
     */
    private function present(Subject $subject, AiTask $task): array
    {
        return [
            'image_url' => $subject->image_ref,
            'subject_id' => $subject->id,
            'task_id' => $task->id,
            'subject_analysis_task_id' => $task->id,
            'status' => $subject->status,
            'appearance_gender' => $subject->status === 'succeeded' ? $subject->appearance_gender : null,
            'error_code' => $task->status === 'failed' ? $task->error_code : null,
            'error_message' => $task->status === 'failed' ? $task->error_message : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{pose: string, framing: string, background: string, current_clothing: array<int, string>, appearance_gender: string}|null
     */
    private function normalizeResult(array $data): ?array
    {
        foreach (['pose', 'framing', 'background'] as $field) {
            if (! array_key_exists($field, $data) || (! is_string($data[$field]) && $data[$field] !== null)) {
                return null;
            }
        }

        if (! array_key_exists('current_clothing', $data) || (! is_array($data['current_clothing']) && $data['current_clothing'] !== null)) {
            return null;
        }

        if (! in_array($data['appearance_gender'] ?? null, ['male', 'female', 'unknown'], true)) {
            return null;
        }

        $clothing = [];

        foreach ((array) ($data['current_clothing'] ?? []) as $item) {
            if (! is_string($item)) {
                return null;
            }

            $clothing[] = mb_substr(trim($item), 0, 120);
        }

        if (count($clothing) > 12) {
            $clothing = array_slice($clothing, 0, 12);
        }

        return [
            'pose' => mb_substr(trim((string) ($data['pose'] ?? '')), 0, 240),
            'framing' => mb_substr(trim((string) ($data['framing'] ?? '')), 0, 240),
            'background' => mb_substr(trim((string) ($data['background'] ?? '')), 0, 240),
            'current_clothing' => $clothing,
            'appearance_gender' => $data['appearance_gender'],
        ];
    }
}
