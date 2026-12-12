<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessOutfitPlanTask;
use App\Jobs\ProcessRecognitionTask;
use App\Jobs\ProcessVisualTask;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use App\Support\AiQueueGuard;
use InvalidArgumentException;
use Laravel\Ai\AiManager;
use Laravel\Ai\Enums\Lab;
use LogicException;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class AiConfigController extends Controller
{
    #[Get('ai-config', name: 'admin.ai-config.show')]
    public function show(AiManager $ai, AiQueueGuard $queue): array
    {
        return [200, [
            'operations' => [
                'recognition' => $this->operation($ai, $queue, new ProcessRecognitionTask(0), 'text'),
                'plan' => $this->operation($ai, $queue, new ProcessOutfitPlanTask(0), 'text'),
                'mannequin_render' => $this->operation($ai, $queue, new ProcessVisualTask(0), 'mannequin'),
                'try_on' => $this->operation($ai, $queue, new ProcessVisualTask(0), 'try_on'),
            ],
            'quota' => ['enforced' => false, 'limits' => null],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(
        AiManager $ai,
        AiQueueGuard $queue,
        ProcessRecognitionTask|ProcessOutfitPlanTask|ProcessVisualTask $job,
        string $capability,
    ): array {
        $providerName = config($capability === 'text' ? 'ai.default' : 'ai.default_for_images');
        $providerName = $capability === 'text' && $providerName instanceof Lab ? $providerName->value : $providerName;
        $provider = null;
        $model = null;
        $reason = null;

        if (! is_string($providerName) || ! array_key_exists($providerName, config('ai.providers', []))) {
            $reason = '服务端 AI 服务商配置缺失或不支持当前任务能力。';
        } else {
            $provider = $providerName;

            try {
                $model = $capability === 'text'
                    ? $ai->textProvider($provider)->defaultTextModel()
                    : $ai->imageProvider($provider)->defaultImageModel();
                $reason = $queue->error($job->timeout, $capability);
            } catch (InvalidArgumentException|LogicException) {
                $reason = '服务端 AI 服务商配置缺失或不支持当前任务能力。';
            }
        }

        return [
            'provider' => $provider,
            'model' => $model,
            'state' => $reason === null ? 'unverified' : 'unavailable',
            'reason' => $reason,
            'job_timeout_seconds' => $job->timeout,
            'max_attempts' => $job->tries,
            'backoff_seconds' => $job->backoff(),
        ];
    }
}
