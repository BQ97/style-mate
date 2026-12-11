<?php

namespace App\Support;

use InvalidArgumentException;
use Laravel\Ai\AiManager;
use LogicException;

class AiQueueGuard
{
    public function __construct(public AiManager $ai) {}

    public function error(int $timeout, string $capability): ?string
    {
        $connection = config('queue.default');

        if (app()->environment('production') && $connection === 'sync') {
            return '生产环境必须配置异步任务队列。';
        }

        $retryAfter = config("queue.connections.{$connection}.retry_after");

        if (is_numeric($retryAfter) && (int) $retryAfter <= $timeout) {
            return '任务队列 retry_after 必须大于任务超时。';
        }

        try {
            $provider = match ($capability) {
                'text' => $this->ai->textProvider(),
                'mannequin', 'try_on' => $this->ai->imageProvider(config('ai.default_for_images')),
                default => throw new InvalidArgumentException('Unsupported AI capability.'),
            };
        } catch (InvalidArgumentException|LogicException) {
            return '服务端 AI 服务商配置缺失或不支持当前任务能力。';
        }

        $model = $capability === 'text' ? $provider->defaultTextModel() : $provider->defaultImageModel();

        if (blank($model)) {
            return '服务端 AI 服务商未配置可用模型。';
        }

        return null;
    }
}
