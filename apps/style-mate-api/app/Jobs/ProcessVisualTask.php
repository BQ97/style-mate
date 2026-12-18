<?php

namespace App\Jobs;

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Outfit;
use App\Models\Subject;
use App\Support\AiTaskAttemptRecorder;
use App\Support\CurrentStore;
use App\Support\PublicImageStore;
use App\Support\VisualGenerationInput;
use App\Support\VisualImageGenerator;
use App\Support\VisualTaskIssuer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\ImageResponse;
use Throwable;

class ProcessVisualTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 80;

    public bool $failOnTimeout = true;

    /**
     * Create a queued image task processor.
     */
    public function __construct(public int $taskId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(VisualTaskIssuer $issuer, PublicImageStore $images, CurrentStore $currentStore): void
    {
        $task = AiTask::query()->find($this->taskId);
        $operation = $task?->input['operation'] ?? null;

        if (
            $task === null || ! in_array($operation, ['mannequin_render', 'try_on'], true)
            || in_array($task->status, ['succeeded', 'failed'], true)
        ) {
            return;
        }

        app(AiTaskAttemptRecorder::class)->record($task, fn () => $this->process($task, $operation, $issuer, $images, $currentStore));
    }

    private function process(AiTask $task, string $operation, VisualTaskIssuer $issuer, PublicImageStore $images, CurrentStore $currentStore): ?ImageResponse
    {
        $task->update(['status' => 'processing', 'error_code' => null, 'error_message' => null]);
        $configKey = $operation === 'mannequin_render' ? 'mannequin' : 'try_on';

        $actor = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;

        if (
            $actor === null || $actor->status !== 'active'
            || ($task->created_by_employee_id !== null && $currentStore->id($actor) !== $task->store_id)
        ) {
            $this->failTask($task, 'source_unavailable', '图片素材或访问权限已失效。');

            return null;
        }

        $refs = $task->input['image_refs'] ?? [];

        if (! is_array($refs) || $refs === [] || collect($refs)->contains(fn ($ref): bool => ! $images->exists($ref))) {
            $this->failTask($task, 'source_unavailable', '图片素材或访问权限已失效。');

            return null;
        }

        if ($operation === 'try_on') {
            $subjectImageRef = $task->input['subject_image_ref'] ?? $task->input['person_image_ref'] ?? null;
            if (! $issuer->sourcesAvailable($task, $actor) || ! is_string($subjectImageRef) || ! $images->uploadedImageExists($subjectImageRef)) {
                $this->failTask($task, 'source_unavailable', '本人照片已失效。');

                return null;
            }
        }

        $outfit = $operation === 'mannequin_render' ? Outfit::query()->find($task->outfit_id) : null;

        if ($operation === 'mannequin_render' && ($outfit === null || $issuer->fingerprint($outfit) !== ($task->input['fingerprint'] ?? null))) {
            $this->failTask($task, 'stale_outfit', '方案单品已变化，请重新生成展示图。');

            return null;
        }

        $subjectImageRef = $task->input['subject_image_ref'] ?? null;
        $subjectDescription = $task->input['subject_description'] ?? null;
        $imageMode = $task->input['image_mode'] ?? 'composite';
        $templateVersion = $task->input['template_version'] ?? VisualImageGenerator::PROMPT_TEMPLATE_VERSION;
        $inferenceParameters = $task->input['inference_parameters'] ?? VisualImageGenerator::INFERENCE_PARAMETERS;

        if (
            ! is_string($subjectImageRef) || ! $images->exists($subjectImageRef)
            || ! is_string($subjectDescription) || trim($subjectDescription) === ''
            || ! is_string($imageMode) || ! in_array($imageMode, ['composite', 'separate'], true)
            || ! is_string($templateVersion)
            || ! in_array($templateVersion, VisualGenerationInput::SUPPORTED_PROMPT_TEMPLATE_VERSIONS, true)
            || ! is_array($inferenceParameters)
        ) {
            $this->failTask($task, 'invalid_generation_input', '生成图片所需的主体描述、模板版本或输入参数无效。');

            return null;
        }

        $response = VisualImageGenerator::generate(new VisualGenerationInput(
            scene: $operation === 'mannequin_render' ? 'mannequin' : 'person',
            subjectImageRef: $subjectImageRef,
            subjectDescription: $subjectDescription,
            garmentRefs: $refs,
            garmentAttributes: $task->input['garment_attributes'] ?? [],
            mode: $imageMode,
            templateVersion: $templateVersion,
            inferenceParameters: $inferenceParameters,
        ));
        $extension = match ($response->firstImage()->mime()) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
        $imageRef = "generated/{$configKey}/{$task->id}/".Str::uuid().'.'.$extension;

        if (! $images->put($imageRef, (string) $response)) {
            $this->failTask($task, 'storage_error', '生成图片无法保存，请重试。');

            return $response;
        }

        $committed = DB::transaction(function () use ($task, $operation, $issuer, $imageRef, $actor, $images, $currentStore): bool {
            $current = AiTask::query()->whereKey($task->id)->lockForUpdate()->first();

            if ($current === null || $current->trashed() || $current->status === 'failed') {
                return false;
            }

            $activeActor = $actor->fresh();

            if (
                $activeActor === null || $activeActor->status !== 'active'
                || ($activeActor instanceof Employee && $currentStore->id($activeActor) !== $current->store_id)
            ) {
                $this->failTask($current, 'source_unavailable', '图片素材或访问权限已失效。');
                $task->status = $current->status;
                $task->error_code = $current->error_code;

                return false;
            }

            $subjectImageRef = $current->input['subject_image_ref'] ?? $current->input['person_image_ref'] ?? null;
            if ($operation === 'try_on' && (! $issuer->sourcesAvailable($current, $activeActor)
                || ! is_string($subjectImageRef) || ! $images->uploadedImageExists($subjectImageRef))) {
                $this->failTask($current, 'source_unavailable', '图片素材或访问权限已失效。');
                $task->status = $current->status;
                $task->error_code = $current->error_code;

                return false;
            }

            if ($operation === 'mannequin_render') {
                $outfit = Outfit::query()->whereKey($current->outfit_id)->lockForUpdate()->first();

                if ($outfit === null || $issuer->fingerprint($outfit) !== ($current->input['fingerprint'] ?? null)) {
                    $this->failTask($current, 'stale_outfit', '方案单品已变化，请重新生成展示图。');
                    $task->status = $current->status;
                    $task->error_code = $current->error_code;

                    return false;
                }

                $outfit->mannequin_image_ref = $imageRef;
                $outfit->save();
            }

            $current->update(['status' => 'succeeded', 'result' => ['image_ref' => $imageRef]]);
            if (
                $operation === 'try_on'
                && $activeActor instanceof Customer
                && ($current->input['apply_as_default_subject'] ?? false) === true
            ) {
                $subjectId = $current->input['subject_id'] ?? null;
                $subject = is_int($subjectId) ? Subject::query()->whereKey($subjectId)
                    ->where('customer_id', $activeActor->id)
                    ->where('status', 'succeeded')
                    ->first() : null;

                if ($subject !== null) {
                    $defaultSubjectAtSubmission = $current->input['default_subject_id_at_submission'] ?? null;
                    $customerQuery = Customer::query()->whereKey($activeActor->id);

                    if ($defaultSubjectAtSubmission === null) {
                        $customerQuery->whereNull('default_subject_id');
                    } else {
                        $customerQuery->where('default_subject_id', $defaultSubjectAtSubmission);
                    }

                    $customerQuery->update(['default_subject_id' => $subject->id]);
                }
            }
            $task->status = 'succeeded';

            return true;
        });

        if (! $committed) {
            $images->delete($imageRef);
        }

        return $response;
    }

    public function failed(?Throwable $exception): void
    {
        AiTask::query()->whereKey($this->taskId)->whereNotIn('status', ['succeeded', 'failed'])->update([
            'status' => 'failed',
            'error_code' => 'provider_error',
            'error_message' => '图片生成服务暂时不可用，请稍后重试。',
        ]);
    }

    private function failTask(AiTask $task, string $code, string $message): void
    {
        $task->update(['status' => 'failed', 'error_code' => $code, 'error_message' => $message]);
    }
}
