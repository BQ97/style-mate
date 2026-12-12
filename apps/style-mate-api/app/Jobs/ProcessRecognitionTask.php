<?php

namespace App\Jobs;

use App\Ai\Agents\RecognitionAgent;
use App\Models\AiTask;
use Illuminate\Support\Facades\Storage;
use App\Support\AiTaskAttemptRecorder;
use App\Support\CurrentStore;
use App\Support\RecognitionResultMapper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Laravel\Ai\Files\Image as ImageAttachment;
use Throwable;

class ProcessRecognitionTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    /**
     * Create a queued recognition task processor.
     */
    public function __construct(public int $taskId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(RecognitionResultMapper $mapper, CurrentStore $currentStore): void
    {
        $task = AiTask::query()->find($this->taskId);

        if ($task === null || $task->task_type !== 'recognition' || in_array($task->status, ['succeeded', 'failed'], true)) {
            return;
        }

        app(AiTaskAttemptRecorder::class)->record($task, fn() => $this->process($task, $mapper, $currentStore));
    }

    private function process(AiTask $task, RecognitionResultMapper $mapper, CurrentStore $currentStore): void
    {
        $task->update(['status' => 'processing', 'error_code' => null, 'error_message' => null]);

        $owner = $task->created_by_employee_id === null ? $task->createdByCustomer : $task->createdByEmployee;
        $imageRef = $task->input['image_ref'] ?? null;

        if (
            $owner === null || $owner->status !== 'active' || ! is_string($imageRef)
            || ! Storage::exists($imageRef)
            || ($task->created_by_employee_id !== null && $currentStore->id($owner) !== $task->store_id)
        ) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '识别图片或访问权限已失效。']);

            return;
        }

        $response = (new RecognitionAgent)->prompt(
            'Identify the garment in this single image and provide editable attribute candidates.',
            attachments: [ImageAttachment::fromStorage($imageRef, (string) config('filesystems.default'))],
            timeout: 45,
        );

        $result = $mapper->map($response->toArray());

        if ($result === null) {
            $task->update(['status' => 'failed', 'error_code' => 'invalid_model_output', 'error_message' => '识别结果无法使用，请重试或手动录入。']);

            return;
        }

        $currentOwner = $owner->fresh();

        if (
            $currentOwner === null || $currentOwner->status !== 'active'
            || ! Storage::exists($imageRef)
            || ($task->created_by_employee_id !== null && $currentStore->id($currentOwner) !== $task->store_id)
        ) {
            $task->update(['status' => 'failed', 'error_code' => 'source_unavailable', 'error_message' => '识别图片或访问权限已失效。']);

            return;
        }

        $task->update(['status' => 'succeeded', 'result' => $result, 'error_code' => null, 'error_message' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        AiTask::query()->whereKey($this->taskId)->whereNotIn('status', ['succeeded', 'failed'])->update([
            'status' => 'failed',
            'error_code' => 'provider_error',
            'error_message' => '衣物识别服务暂时不可用，请稍后重试。',
        ]);
    }
}
