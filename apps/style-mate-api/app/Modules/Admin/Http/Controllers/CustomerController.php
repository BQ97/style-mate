<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerIndexRequest;
use App\Http\Requests\Admin\UpdateCustomerStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class CustomerController extends Controller
{
    /**
     * 分页查询顾客，并支持关键词和状态筛选。
     *
     * @param  CustomerIndexRequest  $request  分页参数、关键词及账号状态筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('customers', name: 'admin.customer.index')]
    public function index(CustomerIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 分页查询顾客，仅返回后台管理所需字段。
        return $this->notImplemented();
    }

    /**
     * 查询顾客资料及其服务领取记录摘要。
     *
     * @param  int  $customerId  要查询的顾客编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer: array<string, mixed>, claim_summary: array<string, int>}}
     */
    #[Get('customers/{customerId}', name: 'admin.customer.show')]
    public function show(int $customerId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 返回最小化个人信息后的顾客资料和领取记录摘要。
        return $this->notImplemented();
    }

    /**
     * 启用或禁用顾客账号。
     *
     * @param  int  $customerId  要更新状态的顾客编号。
     * @param  UpdateCustomerStatusRequest  $request  目标顾客状态。
     * @return array{0: int, 1: string}|array{0: int, 1: array{customer_id: int, status: 'active'|'disabled'}}
     */
    #[Patch('customers/{customerId}/status', name: 'admin.customer.update-status')]
    public function updateStatus(int $customerId, UpdateCustomerStatusRequest $request): array
    {
        $param = $request->validated();

        // TODO: 更新顾客状态并落实其对账号访问的影响。
        return $this->notImplemented();
    }
}
