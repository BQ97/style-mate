<?php

namespace App\Support;

use App\Models\AiTask;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\GeneratingImage;
use Laravel\Ai\Events\ImageFailed;
use Laravel\Ai\Events\ImageGenerated;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\ImageResponse;
use Throwable;

class AiModelCallRecorder
{
    /**
     * @var list<array{attempt_id: int, task: AiTask}>
     */
    private static array $contexts = [];

    public static function pushContext(int $attemptId, AiTask $task): void
    {
        self::$contexts[] = ['attempt_id' => $attemptId, 'task' => $task];
    }

    public static function popContext(): void
    {
        array_pop(self::$contexts);
    }

    public static function onPromptingAgent(PromptingAgent $event): void
    {
        // Text requests are recorded by StartingStep to preserve each actual supplier request.

    }

    public static function onStartingStep(StartingStep $event): void
    {
        $context = self::context();
        if ($context === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        $lines = [];
        foreach ($event->messages as $message) {
            $role = $message->role->value ?? (string) $message->role;
            $content = is_string($message->content) ? $message->content : '';
            $lines[] = $role.': '.$content;
        }
        $instructions = trim((string) $event->agent->instructions());
        $finalPrompt = trim($instructions."\n\n".implode("\n", $lines));
        $provider = method_exists($event->provider, 'name') ? $event->provider->name() : (string) $event->provider;

        self::startCall(
            $context,
            $event->invocationId,
            $provider,
            $event->model,
            $finalPrompt,
            self::taskImageReferences($context['task']),
            null,
            $event->stepNumber,
        );
    }

    public static function onStepCompleted(StepCompleted $event): void
    {
        if (self::context() === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        $response = $event->response;
        $raw = $response->raw;
        $handlerStats = $raw instanceof Response ? $raw->handlerStats() : [];
        $call = self::processingCall($event->invocationId, $event->stepNumber);
        if ($call === null) {
            return;
        }

        $completed = now();
        $sent = Carbon::parse($call->sent_at);
        DB::table('ai_model_calls')->where('id', $call->id)->update([
            'status' => 'succeeded',
            'provider' => $response->meta->provider ?: $call->provider,
            'model' => $response->meta->model ?: $call->model,
            'http_status' => $raw instanceof Response ? $raw->status() : null,
            'trace_id' => self::traceId($raw),
            'response_result' => json_encode($response->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'input_tokens' => $response->usage->inputTokens > 0 ? $response->usage->inputTokens : null,
            'output_tokens' => $response->usage->outputTokens > 0 ? $response->usage->outputTokens : null,
            'first_byte_ms' => self::timingMs($handlerStats, 'starttransfer_time'),
            'total_ms' => self::timingMs($handlerStats, 'total_time') ?? max(0, (int) $sent->diffInMilliseconds($completed, false)),
            'connect_ms' => self::timingMs($handlerStats, 'connect_time'),
            'tls_ms' => null,
            'completed_at' => $completed,
            'updated_at' => $completed,
        ]);
    }

    public static function onStepFailed(StepFailed $event): void
    {
        if (self::context() === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        $call = self::processingCall($event->invocationId, $event->stepNumber);
        if ($call === null) {
            return;
        }

        $completed = now();
        $raw = method_exists($event->exception, 'response') ? $event->exception->response() : null;
        $handlerStats = $raw instanceof Response ? $raw->handlerStats() : [];
        $sent = Carbon::parse($call->sent_at);
        DB::table('ai_model_calls')->where('id', $call->id)->update([
            'status' => 'failed',
            'http_status' => $raw instanceof Response ? $raw->status() : null,
            'trace_id' => $raw instanceof Response ? self::traceId($raw) : null,
            'input_tokens' => $event->usage?->inputTokens > 0 ? $event->usage->inputTokens : null,
            'output_tokens' => $event->usage?->outputTokens > 0 ? $event->usage->outputTokens : null,
            'first_byte_ms' => self::timingMs($handlerStats, 'starttransfer_time'),
            'total_ms' => self::timingMs($handlerStats, 'total_time') ?? max(0, (int) $sent->diffInMilliseconds($completed, false)),
            'connect_ms' => self::timingMs($handlerStats, 'connect_time'),
            'tls_ms' => null,
            'error_code' => self::stableErrorCode($event->exception),
            'completed_at' => $completed,
            'updated_at' => $completed,
        ]);
    }

    public static function onGeneratingImage(GeneratingImage $event): void
    {
        $context = self::context();
        if ($context === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        [$dimensions, $bytes] = self::attachmentMetadata($event->prompt->attachments->all());

        self::startCall(
            $context,
            $event->invocationId,
            $event->provider->name(),
            $event->model,
            $event->prompt->prompt,
            self::taskImageReferences($context['task']),
            $event->prompt->attachments->count(),
            0,
            $dimensions,
            $bytes,
            null,
            'pending',
        );

        self::pruneOrphanedAttachmentFiles($context['task']->id);
        [$processedAttachmentReferences, $processedAttachmentStatus] = self::processedAttachmentReferences(
            $context,
            $event->invocationId,
            $event->prompt->attachments->all(),
        );

        try {
            DB::table('ai_model_calls')
                ->where('invocation_id', $event->invocationId)
                ->where('step_number', 0)
                ->where('status', 'processing')
                ->orderByDesc('id')
                ->update([
                    'processed_attachment_references' => $processedAttachmentReferences === null ? null : json_encode($processedAttachmentReferences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'processed_attachment_status' => $processedAttachmentStatus,
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            if ($processedAttachmentReferences !== null) {
                foreach ($processedAttachmentReferences as $reference) {
                    Storage::disk('public')->delete($reference);
                }
            }

            throw $exception;
        }
    }

    public static function onAgentPrompted(AgentPrompted $event): void
    {
        self::finishSuccessfulCall($event->invocationId, $event->response);
    }

    public static function onImageGenerated(ImageGenerated $event): void
    {
        self::finishSuccessfulCall($event->invocationId, $event->response);
    }

    public static function onAgentFailed(AgentFailed $event): void
    {
        self::finishFailedCall($event->invocationId, $event->exception);
    }

    public static function onAgentFailedOver(AgentFailedOver $event): void
    {
        self::finishFailedCall($event->invocationId, $event->exception);
    }

    public static function onImageFailed(ImageFailed $event): void
    {
        self::finishFailedCall($event->invocationId, $event->exception);
    }

    /**
     * @param  array{attempt_id: int, task: AiTask}  $context
     * @param  list<string>|null  $imageReferences
     */
    private static function startCall(
        array $context,
        string $invocationId,
        string $provider,
        string $model,
        string $prompt,
        ?array $imageReferences,
        ?int $attachmentCount,
        int $stepNumber = 0,
        ?array $processedDimensions = null,
        ?int $processedBytes = null,
        ?array $processedAttachmentReferences = null,
        ?string $processedAttachmentStatus = null,
    ): void {
        $task = $context['task'];
        $now = now();
        $operation = is_string($task->operation)
            ? $task->operation
            : (is_string($task->input['operation'] ?? null) ? $task->input['operation'] : 'unknown');
        $inputMode = is_string($task->input['image_mode'] ?? null) ? $task->input['image_mode'] : null;
        $inference = is_array($task->input['inference_parameters'] ?? null)
            ? $task->input['inference_parameters']
            : null;
        $references = $imageReferences ?? self::taskImageReferences($task);
        [$dimensions, $bytes] = $processedDimensions !== null || $processedBytes !== null
            ? [$processedDimensions, $processedBytes]
            : self::imageMetadata($references);

        if ($attachmentCount === null) {
            $attachmentCount = count($references ?? []);
        }

        DB::table('ai_model_calls')->insert([
            'ai_task_id' => $task->id,
            'ai_task_attempt_id' => $context['attempt_id'],
            'step_number' => $stepNumber,
            'invocation_id' => $invocationId,
            'operation' => $operation,
            'status' => 'processing',
            'provider' => $provider,
            'model' => $model,
            'final_prompt' => $prompt,
            'prompt_length' => mb_strlen($prompt),
            'image_references' => $references === null ? null : json_encode($references, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'processed_image_count' => $attachmentCount,
            'processed_input_bytes' => $bytes,
            'processed_dimensions' => $dimensions === null ? null : json_encode($dimensions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'processed_attachment_references' => $processedAttachmentReferences === null ? null : json_encode($processedAttachmentReferences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'processed_attachment_status' => $processedAttachmentStatus,
            'input_mode' => $inputMode,
            'inference_parameters' => $inference === null ? null : json_encode($inference, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'proxy_used' => self::proxyUsed(),
            'sent_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private static function finishSuccessfulCall(string $invocationId, AgentResponse|ImageResponse $response): void
    {
        if (self::context() === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        $call = DB::table('ai_model_calls')
            ->where('invocation_id', $invocationId)
            ->where('status', 'processing')
            ->orderByDesc('id')
            ->first();

        if ($call === null) {
            return;
        }

        $raw = $response->raw;
        $handlerStats = $raw instanceof Response ? $raw->handlerStats() : [];
        $sent = $call->sent_at === null ? null : Carbon::parse($call->sent_at);
        $completed = now();
        $totalMs = $sent !== null ? max(0, (int) $sent->diffInMilliseconds($completed, false)) : null;
        $httpStatus = $raw instanceof Response ? $raw->status() : null;
        $traceId = self::traceId($raw);
        $firstByteMs = self::timingMs($handlerStats, 'starttransfer_time');
        $connectMs = self::timingMs($handlerStats, 'connect_time');
        $tlsMs = null;

        $structured = $response instanceof AgentResponse ? $response->toArray() : [
            'image_count' => $response->count(),
            'images' => $response->images->map(fn ($image): array => ['mime' => $image->mime()])->all(),
        ];

        DB::table('ai_model_calls')->where('id', $call->id)->update([
            'status' => 'succeeded',
            'provider' => $response->meta->provider ?: $call->provider,
            'model' => $response->meta->model ?: $call->model,
            'http_status' => $httpStatus,
            'trace_id' => $traceId,
            'response_result' => json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'input_tokens' => $response->usage->inputTokens > 0 ? $response->usage->inputTokens : null,
            'output_tokens' => $response->usage->outputTokens > 0 ? $response->usage->outputTokens : null,
            'first_byte_ms' => $firstByteMs,
            'total_ms' => self::timingMs($handlerStats, 'total_time') ?? $totalMs,
            'connect_ms' => $connectMs,
            'tls_ms' => $tlsMs,
            'completed_at' => $completed,
            'updated_at' => $completed,
        ]);

    }

    private static function finishFailedCall(string $invocationId, Throwable $exception): void
    {
        if (self::context() === null || ! Schema::hasTable('ai_model_calls')) {
            return;
        }

        $call = DB::table('ai_model_calls')
            ->where('invocation_id', $invocationId)
            ->where('status', 'processing')
            ->orderByDesc('id')
            ->first();

        if ($call === null) {
            return;
        }

        $raw = method_exists($exception, 'response') ? $exception->response() : null;
        $handlerStats = $raw instanceof Response ? $raw->handlerStats() : [];
        $completed = now();
        $sent = $call->sent_at === null ? null : Carbon::parse($call->sent_at);

        DB::table('ai_model_calls')->where('id', $call->id)->update([
            'status' => 'failed',
            'http_status' => $raw instanceof Response ? $raw->status() : null,
            'trace_id' => $raw instanceof Response ? self::traceId($raw) : null,
            'first_byte_ms' => self::timingMs($handlerStats, 'starttransfer_time'),
            'total_ms' => self::timingMs($handlerStats, 'total_time')
                ?? ($sent !== null ? max(0, (int) $sent->diffInMilliseconds($completed, false)) : null),
            'connect_ms' => self::timingMs($handlerStats, 'connect_time'),
            'tls_ms' => null,
            'error_code' => self::stableErrorCode($exception),
            'completed_at' => $completed,
            'updated_at' => $completed,
        ]);
    }

    /**
     * @param  list<object>|array<object>  $attachments
     * @return list<string>|null
     */
    private static function agentImageReferences(array $attachments): ?array
    {
        if ($attachments === []) {
            return null;
        }

        $references = [];
        foreach ($attachments as $attachment) {
            $references[] = is_object($attachment) && method_exists($attachment, '__toString')
                ? get_class($attachment)
                : get_debug_type($attachment);
        }

        return $references;
    }

    /**
     * @return list<string>|null
     */
    private static function taskImageReferences(AiTask $task): ?array
    {
        $refs = [];
        foreach ([$task->input['subject_image_ref'] ?? $task->input['person_image_ref'] ?? null, $task->input['image_ref'] ?? null] as $ref) {
            if (is_string($ref) && ! in_array($ref, $refs, true)) {
                $refs[] = $ref;
            }
        }
        foreach ((array) ($task->input['image_refs'] ?? []) as $ref) {
            if (is_string($ref)) {
                $refs[] = $ref;
            }
        }

        return $refs === [] ? null : $refs;
    }

    /**
     * @param  list<string>|null  $references
     * @return array{0: list<array{width: int, height: int}>|null, 1: int|null}
     */
    private static function imageMetadata(?array $references): array
    {
        if ($references === null) {
            return [null, null];
        }

        $dimensions = [];
        $bytes = 0;
        foreach ($references as $ref) {
            $contents = Storage::disk('public')->get($ref);
            if (! is_string($contents) || $contents === '') {
                continue;
            }
            $bytes += strlen($contents);
            $size = @getimagesizefromstring($contents);
            if (is_array($size) && isset($size[0], $size[1])) {
                $dimensions[] = ['width' => (int) $size[0], 'height' => (int) $size[1]];
            }
        }

        return [$dimensions === [] ? null : $dimensions, $bytes > 0 ? $bytes : null];
    }

    private static function traceId(?Response $response): ?string
    {
        if (! $response instanceof Response) {
            return null;
        }
        foreach (['x-request-id', 'request-id', 'x-trace-id', 'traceparent', 'x-correlation-id'] as $header) {
            $value = $response->header($header);
            if (is_string($value) && trim($value) !== '') {
                return mb_substr(trim($value), 0, 255);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private static function timingMs(array $stats, string $primary, ?string $subtract = null): ?int
    {
        $value = $stats[$primary] ?? null;
        if (! is_numeric($value)) {
            return null;
        }
        $milliseconds = (float) $value * 1000;
        if ($subtract !== null && is_numeric($stats[$subtract] ?? null)) {
            $milliseconds -= (float) $stats[$subtract] * 1000;
        }

        return max(0, (int) round($milliseconds));
    }

    private static function proxyUsed(): bool
    {
        foreach (['HTTPS_PROXY', 'HTTP_PROXY', 'ALL_PROXY'] as $key) {
            if (is_string(getenv($key)) && trim((string) getenv($key)) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function stableErrorCode(Throwable $exception): string
    {
        $class = strtolower(class_basename($exception));

        return str_contains($class, 'timeout') ? 'timeout'
            : (str_contains($class, 'connection') ? 'connection_error'
                : (str_contains($class, 'requestexception') ? 'http_error' : 'provider_error'));
    }

    public static function pruneOrphanedAttachmentFiles(?int $taskId = null, int $olderThanMinutes = 10): int
    {
        $disk = Storage::disk('public');
        $referenced = [];
        $query = DB::table('ai_model_calls')
            ->whereNotNull('processed_attachment_references');
        if ($taskId !== null) {
            $query->where('ai_task_id', $taskId);
        }
        $rows = $query->pluck('processed_attachment_references');
        foreach ($rows as $encoded) {
            if (! is_string($encoded)) {
                continue;
            }
            $references = json_decode($encoded, true);
            if (! is_array($references)) {
                continue;
            }
            foreach ($references as $reference) {
                if (is_string($reference)) {
                    $referenced[$reference] = true;
                }
            }
        }

        $cutoff = now()->subMinutes($olderThanMinutes)->getTimestamp();
        $deleted = 0;
        $directories = $taskId === null
            ? $disk->directories('ai-diagnostics')
            : ($disk->exists('ai-diagnostics/'.$taskId) ? ['ai-diagnostics/'.$taskId] : []);

        foreach ($directories as $directory) {
            foreach ($disk->allFiles($directory) as $file) {
                if (isset($referenced[$file])) {
                    continue;
                }
                $modified = $disk->lastModified($file);
                if (! is_int($modified) || $modified >= $cutoff) {
                    continue;
                }
                $disk->delete($file);
                $deleted++;
            }
            if ($disk->allFiles($directory) === []) {
                $disk->deleteDirectory($directory);
            }
        }

        return $deleted;
    }

    /**
     * @param  array{attempt_id: int, task: AiTask}  $context
     * @param  list<object>|array<object>  $attachments
     * @return array{0: list<string>|null, 1: string}
     */
    private static function processedAttachmentReferences(array $context, string $invocationId, array $attachments): array
    {
        if ($attachments === []) {
            return [null, 'not_applicable'];
        }

        $references = [];
        $invocationKey = substr(hash('sha256', $invocationId), 0, 24);
        $directory = 'ai-diagnostics/'.(int) $context['task']->id.'/'.(int) $context['attempt_id'].'/'.$invocationKey;

        foreach (array_values($attachments) as $index => $attachment) {
            $contents = null;
            if ($attachment instanceof StoredImage
                && ($attachment->disk ?? 'public') === 'public'
                && is_string($attachment->path)) {
                $storedContents = Storage::disk('public')->get($attachment->path);
                $contents = is_string($storedContents) ? $storedContents : null;
            } elseif (method_exists($attachment, 'content')) {
                $candidate = $attachment->content();
                $contents = is_string($candidate) ? $candidate : null;
            }

            if (! is_string($contents) || $contents === '') {
                foreach ($references as $reference) {
                    if (str_starts_with($reference, 'ai-diagnostics/')) {
                        Storage::disk('public')->delete($reference);
                    }
                }

                return [null, 'write_failed'];
            }

            $reference = $directory.'/attachment-'.$index.'.png';
            if (! Storage::disk('public')->put($reference, $contents)) {
                foreach ($references as $savedReference) {
                    if (str_starts_with($savedReference, 'ai-diagnostics/')) {
                        Storage::disk('public')->delete($savedReference);
                    }
                }

                return [null, 'write_failed'];
            }

            $references[] = $reference;
        }

        return count($references) === count($attachments)
            ? [array_values($references), 'available']
            : [null, 'write_failed'];
    }

    private static function processingCall(string $invocationId, int $stepNumber): ?object
    {
        return DB::table('ai_model_calls')
            ->where('invocation_id', $invocationId)
            ->where('step_number', $stepNumber)
            ->where('status', 'processing')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<object>|array<object>  $attachments
     * @return array{0: list<array{width: int, height: int}>|null, 1: int|null}
     */
    private static function attachmentMetadata(array $attachments): array
    {
        $dimensions = [];
        $bytes = 0;

        foreach ($attachments as $attachment) {
            if (! is_object($attachment) || ! method_exists($attachment, 'content')) {
                continue;
            }
            $contents = $attachment->content();
            if (! is_string($contents) || $contents === '') {
                continue;
            }
            $bytes += strlen($contents);
            $size = @getimagesizefromstring($contents);
            if (is_array($size) && isset($size[0], $size[1])) {
                $dimensions[] = ['width' => (int) $size[0], 'height' => (int) $size[1]];
            }
        }

        return [$dimensions === [] ? null : $dimensions, $bytes > 0 ? $bytes : null];
    }

    /**
     * @return array{attempt_id: int, task: AiTask}|null
     */
    private static function context(): ?array
    {
        return self::$contexts === [] ? null : self::$contexts[array_key_last(self::$contexts)];
    }
}
