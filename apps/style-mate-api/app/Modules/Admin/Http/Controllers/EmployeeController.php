<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateEmployeeRequest;
use App\Http\Requests\Admin\EmployeeIndexRequest;
use App\Http\Requests\Admin\UpdateEmployeeMembershipRequest;
use App\Http\Requests\Admin\UpdateEmployeeRequest;
use App\Http\Requests\Admin\UpdateEmployeeStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Employee;
use App\Models\Store;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\Put;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (isset($filters['store_id'])) {
            $query->whereHas('memberships', fn ($query) => $query->where('store_id', $filters['store_id'])->where('status', 'active'));
        }

        if (isset($filters['keyword'])) {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('nickname', 'like', '%'.$filters['keyword'].'%'));
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Employee $employee): array => [
                ...$employee->only(['id', 'name', 'nickname', 'mobile', 'last_login_at', 'role', 'status']),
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
                ...$member->only(['id', 'store_id', 'name', 'status', 'created_at']),
                'store' => $member->store?->only(['id', 'name']),
            ])->all(),
        ]];
    }

    #[Post('employees', name: 'admin.employee.store')]
    public function store(CreateEmployeeRequest $request): array
    {
        return DB::transaction(function () use ($request): array {
            $employee = Employee::query()->create([
                ...$request->safe()->only(['mobile', 'name', 'nickname']),
                'role' => 'employee',
                'status' => 'active',
            ]);

            AccountManagementAudit::record($request, 'employee.created', 'employee', $employee->id, [], ['role' => 'employee', 'status' => 'active']);

            return [200, ['employee' => $employee->only(['id', 'name', 'nickname', 'role', 'status'])]];
        });
    }

    #[Patch('employees/{employeeId}', name: 'admin.employee.update')]
    public function update(int $employeeId, UpdateEmployeeRequest $request): array
    {
        $fields = $request->safe()->only(['name', 'nickname', 'role']);

        if ($fields === []) {
            return [422, '请提供要更新的员工资料。'];
        }

        return DB::transaction(function () use ($request, $employeeId, $fields): array {
            $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->first();
            if ($employee === null) {
                return [404, '员工不存在。'];
            }

            $oldRole = $employee->role;
            $oldManagerId = null;
            $storeId = null;
            if (isset($fields['role']) && $fields['role'] !== $oldRole) {
                $membership = $employee->memberships()->where('status', 'active')->first();
                $store = $membership === null ? null : Store::query()->whereKey($membership->store_id)->lockForUpdate()->first();
                if ($fields['role'] === 'store_manager') {
                    if ($store === null || $store->status !== 'active' || $employee->status !== 'active') {
                        return [409, '店长必须是启用门店的有效员工。'];
                    }
                    $oldManagerId = $store->manager_employee_id;
                    $storeId = $store->id;
                    if ($oldManagerId !== $employee->id) {
                        if ($oldManagerId !== null) {
                            Employee::query()->whereKey($oldManagerId)->update(['role' => 'employee']);
                        }
                        $store->manager_employee_id = $employee->id;
                        $store->save();
                    }
                } elseif ($store !== null && $store->manager_employee_id === $employee->id) {
                    return [409, '请先将店长交接给其他有效成员。'];
                }
            }

            $employee->update($fields);
            AccountManagementAudit::record($request, 'employee.updated', 'employee', $employee->id,
                ['role' => $oldRole, 'manager_employee_id' => $oldManagerId, 'store_id' => $storeId],
                ['role' => $employee->role, 'manager_employee_id' => $storeId === null ? null : $employee->id, 'store_id' => $storeId, 'changed_fields' => array_keys($fields)]);

            return [200, ['employee' => $employee->only(['id', 'name', 'nickname', 'role', 'status'])]];
        }, attempts: 3);
    }

    #[Put('employees/{employeeId}/membership', name: 'admin.employee.membership.update')]
    public function updateMembership(int $employeeId, UpdateEmployeeMembershipRequest $request): array
    {
        $fields = $request->validated();

        return DB::transaction(function () use ($employeeId, $request, $fields): array {
            $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->first();
            if ($employee === null) {
                return [404, '员工不存在。'];
            }

            $current = $employee->memberships()->whereIn('status', ['active', 'pending'])->lockForUpdate()->first();
            $storeId = $fields['store_id'];
            if ($current !== null && (int) $current->store_id !== (int) $storeId) {
                $oldStore = Store::query()->whereKey($current->store_id)->lockForUpdate()->first();
                if ($current->status === 'active' && $oldStore?->manager_employee_id === $employee->id) {
                    return [409, '请先将店长交接给其他有效成员。'];
                }
            }

            if ($storeId !== null) {
                $store = Store::query()->whereKey($storeId)->lockForUpdate()->first();
                if ($store === null || $store->status !== 'active' || $employee->status !== 'active') {
                    return [409, '只能为启用员工分配启用的门店。'];
                }
            }

            $old = $current?->only(['id', 'store_id', 'status']) ?? [];
            if ($current !== null && (int) $current->store_id !== (int) $storeId) {
                $current->update(['status' => $current->status === 'pending' ? 'rejected' : 'removed']);
                $current = null;
            }
            if ($storeId !== null) {
                if ($current === null) {
                    $current = $employee->memberships()->create(['store_id' => $storeId, 'name' => $fields['name'], 'status' => 'active']);
                } else {
                    $current->update(['name' => $fields['name'], 'status' => 'active']);
                }
            }

            AccountManagementAudit::record($request, 'employee.membership.updated', 'employee', $employee->id, $old, $current?->only(['id', 'store_id', 'status']) ?? []);

            return [200, ['membership' => $current?->only(['id', 'store_id', 'name', 'status'])]];
        }, attempts: 3);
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
        return DB::transaction(function () use ($request, $employeeId): array {
            $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->first();
            if ($employee === null) {
                return [404, '员工不存在。'];
            }
            $oldStatus = $employee->status;
            $employee->update(['status' => $request->validated('status')]);
            if ($employee->status === 'disabled') {
                $employee->tokens()->delete();
            }
            AccountManagementAudit::record($request, 'employee.status.updated', 'employee', $employee->id,
                ['status' => $oldStatus], ['status' => $employee->status]);

            return [200, ['employee_id' => $employee->id, 'status' => $employee->status]];
        });
    }
}
