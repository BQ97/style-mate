<?php

namespace App\Jobs;

use App\Models\AiTask;
use App\Models\Subject;
use App\Support\SubjectPhotoIssuer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessSubjectTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $taskId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(SubjectPhotoIssuer $subjects): void
    {
        $task = AiTask::query()->find($this->taskId);

        if (
            $task === null
            || $task->operation !== 'subject_recognition'
            || in_array($task->status, ['succeeded', 'failed'], true)
        ) {
            return;
        }

        $subjectId = $task->input['subject_id'] ?? null;
        $subject = is_int($subjectId) ? Subject::query()->find($subjectId) : null;

        if ($subject === null) {
            $task->update([
                'status' => 'failed',
                'error_code' => 'source_unavailable',
                'error_message' => '人物照片或访问权限已失效。',
            ]);

            return;
        }

        $subjects->analyze($subject, $task);
    }

    public function failed(?Throwable $exception): void
    {
        $task = AiTask::query()->find($this->taskId);

        if ($task === null) {
            return;
        }

        $task->update([
            'status' => 'failed',
            'error_code' => 'provider_error',
            'error_message' => '人物主体分析服务暂时不可用，请稍后重试。',
        ]);

        $subjectId = $task->input['subject_id'] ?? null;

        if (is_int($subjectId)) {
            Subject::query()->whereKey($subjectId)->update(['status' => 'failed']);
        }
    }
}
