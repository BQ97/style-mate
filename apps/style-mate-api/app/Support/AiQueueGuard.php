<?php

namespace App\Support;

class AiQueueGuard
{
    public function error(int $timeout): ?string
    {
        $connection = config('queue.default');

        if (app()->environment('production') && $connection === 'sync') {
            return '生产环境必须配置异步任务队列。';
        }

        $retryAfter = config("queue.connections.{$connection}.retry_after");

        if (is_numeric($retryAfter) && (int) $retryAfter <= $timeout) {
            return '任务队列 retry_after 必须大于任务超时。';
        }

        return null;
    }
}
