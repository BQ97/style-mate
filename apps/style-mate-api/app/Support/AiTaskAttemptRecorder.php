<?php

namespace App\Support;

use App\Models\AiTask;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\ImageResponse;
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
                'image_mode' => is_string($task->input['image_mode'] ?? null) ? $task->input['image_mode'] : null,
                'template_version' => is_string($task->input['template_version'] ?? null) ? $task->input['template_version'] : null,
                'inference_parameters' => is_array($task->input['inference_parameters'] ?? null)
                    ? json_encode($task->input['inference_parameters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : null,
                'started_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        AiModelCallRecorder::pushContext($attemptId, $task);

        try {
            $response = $execute();

            if ($response instanceof AgentResponse || $response instanceof ImageResponse) {
                $this->recordResponseMetadata($attemptId, $task, $response);
            }
        } catch (Throwable $exception) {
            $this->finish($attemptId, 'failed', 'execution_error');
            AiModelCallRecorder::popContext();

            throw $exception;
        }

        AiModelCallRecorder::popContext();

        if (in_array($task->status, ['succeeded', 'failed'], true)) {
            $this->finish($attemptId, $task->status, $task->status === 'failed' ? $task->error_code : null);
        }
    }

    private function recordResponseMetadata(int $attemptId, AiTask $task, AgentResponse|ImageResponse $response): void
    {
        DB::table('ai_task_attempts')->where('id', $attemptId)->update([
            'provider' => $response->meta->provider,
            'model' => $response->meta->model,
            'input_tokens' => $response->usage->inputTokens > 0 ? $response->usage->inputTokens : null,
            'output_tokens' => $response->usage->outputTokens > 0 ? $response->usage->outputTokens : null,
            'image_mode' => is_string($task->input['image_mode'] ?? null) ? $task->input['image_mode'] : null,
            'template_version' => is_string($task->input['template_version'] ?? null) ? $task->input['template_version'] : null,
            'inference_parameters' => is_array($task->input['inference_parameters'] ?? null)
                ? json_encode($task->input['inference_parameters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'updated_at' => now(),
        ]);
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

        DB::table('ai_model_calls')->where('ai_task_attempt_id', $attemptId)
            ->where('status', 'processing')
            ->update([
                'status' => $status === 'failed' ? 'failed' : 'interrupted',
                'error_code' => $status === 'failed' ? ($errorCode ?: 'execution_error') : null,
                'completed_at' => $now,
                'updated_at' => $now,
            ]);
    }
}
