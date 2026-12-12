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
        $tasks = AiTask::query()->whereBetween('created_at', [$start, $end]);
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
                $query->where('input->operation', $operation);
            }

            $statusCounts = $query->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $succeeded = (int) ($statusCounts['succeeded'] ?? 0);
            $failed = (int) ($statusCounts['failed'] ?? 0);
            $operations[$name] = [
                'pending' => (int) ($statusCounts['pending'] ?? 0),
                'processing' => (int) ($statusCounts['processing'] ?? 0),
                'succeeded' => $succeeded,
                'failed' => $failed,
                'failure_rate' => $succeeded + $failed === 0 ? null : $failed / ($succeeded + $failed),
                'average_duration_ms' => null,
                'cost' => null,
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
