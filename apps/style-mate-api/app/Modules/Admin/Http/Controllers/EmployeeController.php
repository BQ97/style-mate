<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeIndexRequest;
use App\Http\Requests\Admin\UpdateEmployeeStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class EmployeeController extends Controller
{
    /**
     * 分页查询员工，并支持关键词和状态筛选。
     *
     * @param  EmployeeIndexRequest  $request  分页参数、关键词及账号状态筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('employees', name: 'admin.employee.index')]
    public function index(EmployeeIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 分页查询员工并附带所属门店信息。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 返回员工资料和关联的门店成员关系。
        return $this->notImplemented();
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
        $param = $request->validated();

        // TODO: 更新员工状态，并确保禁用账号失去访问权限。
        return $this->notImplemented();
    }
}
