<?php

namespace App\Support;

use App\Models\AiTask;
use Illuminate\Support\Facades\DB;
use Throwable;

class AiTaskAttemptRecorder
{
    public function record(AiTask $task, callable $execute): void
    {
        $attemptId = DB::transaction(function () use ($task): int {
            AiTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            $number = (int) DB::table('ai_task_attempts')->where('ai_task_id', $task->id)->max('attempt_number') + 1;
            $now = now();

            return DB::table('ai_task_attempts')->insertGetId([
                'ai_task_id' => $task->id,
                'attempt_number' => $number,
                'status' => 'processing',
                'started_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        try {
            $execute();
        } catch (Throwable $exception) {
            $this->finish($attemptId, 'failed', 'execution_error');

            throw $exception;
        }

        if (in_array($task->status, ['succeeded', 'failed'], true)) {
            $this->finish($attemptId, $task->status, $task->status === 'failed' ? $task->error_code : null);
        }
    }

    private function finish(int $attemptId, string $status, ?string $errorCode): void
    {
        $now = now();

        DB::table('ai_task_attempts')->where('id', $attemptId)->where('status', 'processing')->update([
            'status' => $status,
            'error_code' => $errorCode,
            'completed_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
