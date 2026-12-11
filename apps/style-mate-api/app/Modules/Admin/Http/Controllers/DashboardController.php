<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\ServiceClaim;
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
     * @return array{0: int, 1: string}|array{0: int, 1: array{stores: int, employees: int, customers: int, service_claims: int, ai_tasks: array<string, int>}}
     */
    #[Get('dashboard/overview', name: 'admin.dashboard.overview')]
    public function overview(BasicRequest $request): array
    {
        $counts = AiTask::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [200, [
            'stores' => Store::query()->count(),
            'employees' => Employee::query()->count(),
            'customers' => Customer::query()->count(),
            'service_claims' => ServiceClaim::query()->count(),
            'ai_tasks' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'processing' => (int) ($counts['processing'] ?? 0),
                'succeeded' => (int) ($counts['succeeded'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
            ],
        ]];
    }
}
