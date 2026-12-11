<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeIndexRequest;
use App\Http\Requests\Admin\UpdateEmployeeStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Employee;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class EmployeeController extends Controller
{
    /**
     * 分页查询员工，并支持关键词和状态筛选。
     *
     * @param  EmployeeIndexRequest  $request  分页参数、关键词及账号状态筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('employees', name: 'admin.employee.index')]
    public function index(EmployeeIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = Employee::query()->with('memberships.store:id,name');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['keyword'])) {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('nickname', 'like', '%'.$filters['keyword'].'%'));
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Employee $employee): array => [
                ...$employee->only(['id', 'name', 'nickname', 'role', 'status']),
                'store' => $employee->memberships->firstWhere('status', 'active')?->store?->only(['id', 'name']),
            ])];

    }

    /**
     * 查询员工资料及其门店成员关系。
     *
     * @param  int  $employeeId  要查询的员工编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee: array<string, mixed>, stores: list<array<string, mixed>>}}
     */
    #[Get('employees/{employeeId}', name: 'admin.employee.show')]
    public function show(int $employeeId, RouteParametersRequest $request): array
    {
        $employee = Employee::query()->with('memberships.store:id,name')->find($employeeId);

        return $employee === null ? [404, '员工不存在。'] : [200, [
            'employee' => $employee->only(['id', 'name', 'nickname', 'role', 'status']),
            'stores' => $employee->memberships->map(fn ($member): array => [
                ...$member->only(['store_id', 'name', 'status', 'created_at']),
                'store' => $member->store?->only(['id', 'name']),
            ])->all(),
        ]];
    }

    /**
     * 启用或禁用员工账号。
     *
     * @param  int  $employeeId  要更新状态的员工编号。
     * @param  UpdateEmployeeStatusRequest  $request  目标员工状态。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee_id: int, status: 'active'|'disabled'}}
     */
    #[Patch('employees/{employeeId}/status', name: 'admin.employee.update-status')]
    public function updateStatus(int $employeeId, UpdateEmployeeStatusRequest $request): array
    {
        $employee = Employee::query()->find($employeeId);

        if ($employee === null) {
            return [404, '员工不存在。'];
        }

        $employee->update(['status' => $request->validated('status')]);

        return [200, ['employee_id' => $employee->id, 'status' => $employee->status]];
    }
}
