<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Store;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Support\Facades\DB;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class DashboardController extends Controller
{
    /**
     * 返回管理员工作台所需的汇总数量。
     *
     * @param  BasicRequest  $request  当前已认证管理员的请求。
     * @return array{0: int, 1: array<string, mixed>}
     */
    #[Get('dashboard/overview', name: 'admin.dashboard.overview')]
    public function overview(BasicRequest $request): array
    {
        $validated = $request->validate(
            ['days' => ['sometimes', 'integer', 'min:1', 'max:365']],
            [
                'days.integer' => '统计天数必须是整数。',
                'days.min' => '统计天数不能少于1天。',
                'days.max' => '统计天数不能超过365天。',
            ],
        );
        $end = now()->toImmutable();
        $start = $end->subDays((int) ($validated['days'] ?? 30));
        $tasks = AiTask::query()->whereBetween('created_at', [$start, $end])
            ->where(function ($query): void {
                $query->whereIn('task_type', ['recognition', 'try_on'])
                    ->orWhere(function ($query): void {
                        $query->where('task_type', 'outfit')
                            ->whereIn('operation', ['plan', 'mannequin_render']);
                    });
            });
        $counts = (clone $tasks)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $operations = [];

        foreach ([
            'recognition' => ['recognition', null],
            'plan' => ['outfit', 'plan'],
            'mannequin_render' => ['outfit', 'mannequin_render'],
            'try_on' => ['try_on', null],
        ] as $name => [$type, $operation]) {
            $query = (clone $tasks)->where('task_type', $type);

            if ($operation !== null) {
                $query->where('operation', $operation);
            }

            $statusCounts = $query->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $succeeded = (int) ($statusCounts['succeeded'] ?? 0);
            $failed = (int) ($statusCounts['failed'] ?? 0);
            $attempts = DB::table('ai_task_attempts')
                ->join('ai_tasks', 'ai_tasks.id', '=', 'ai_task_attempts.ai_task_id')
                ->whereNull('ai_tasks.deleted_at')
                ->whereBetween('ai_tasks.created_at', [$start, $end])
                ->where('ai_tasks.task_type', $type);

            if ($operation !== null) {
                $attempts->where('ai_tasks.operation', $operation);
            }

            $durationExpression = match (DB::connection()->getDriverName()) {
                'pgsql' => 'EXTRACT(EPOCH FROM (ai_task_attempts.completed_at - ai_task_attempts.started_at)) * 1000',
                'sqlite' => '(julianday(ai_task_attempts.completed_at) - julianday(ai_task_attempts.started_at)) * 86400000',
                default => 'TIMESTAMPDIFF(MICROSECOND, ai_task_attempts.started_at, ai_task_attempts.completed_at) / 1000',
            };
            $averageDuration = (clone $attempts)->whereNotNull('ai_task_attempts.completed_at')
                ->whereColumn('ai_task_attempts.completed_at', '>=', 'ai_task_attempts.started_at')
                ->selectRaw("AVG({$durationExpression}) as average_duration_ms")->value('average_duration_ms');
            $cost = (clone $attempts)
                ->selectRaw('COUNT(*) as attempt_count, COUNT(ai_task_attempts.cost_amount) as known_cost_count, COUNT(DISTINCT ai_task_attempts.cost_currency) as currency_count, SUM(ai_task_attempts.cost_amount) as amount, MIN(ai_task_attempts.cost_currency) as currency')
                ->first();

            $operations[$name] = [
                'pending' => (int) ($statusCounts['pending'] ?? 0),
                'processing' => (int) ($statusCounts['processing'] ?? 0),
                'succeeded' => $succeeded,
                'failed' => $failed,
                'failure_rate' => $succeeded + $failed === 0 ? null : $failed / ($succeeded + $failed),
                'average_duration_ms' => $averageDuration === null ? null : (float) $averageDuration,
                'cost' => (int) $cost->attempt_count > 0
                    && (int) $cost->attempt_count === (int) $cost->known_cost_count
                    && (int) $cost->currency_count === 1 ? $cost->amount : null,
                'cost_currency' => (int) $cost->attempt_count > 0
                    && (int) $cost->attempt_count === (int) $cost->known_cost_count
                    && (int) $cost->currency_count === 1 ? $cost->currency : null,
            ];
        }

        return [200, [
            'stores' => Store::query()->count(),
            'employees' => Employee::query()->count(),
            'customers' => Customer::query()->count(),
            'window' => ['start' => $start->toISOString(), 'end' => $end->toISOString()],
            'ai_tasks' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'processing' => (int) ($counts['processing'] ?? 0),
                'succeeded' => (int) ($counts['succeeded'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
            ],
            'operations' => $operations,
        ]];
    }
}
