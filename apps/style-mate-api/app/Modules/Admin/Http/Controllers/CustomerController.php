<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerIndexRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Customer;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class CustomerController extends Controller
{
    /**
     * 分页查询顾客，并支持关键词和状态筛选。
     *
     * @param  CustomerIndexRequest  $request  分页参数、关键词及账号状态筛选条件。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('customers', name: 'admin.customer.index')]
    public function index(CustomerIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = Customer::query();

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['keyword'])) {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('nickname', 'like', '%'.$filters['keyword'].'%'));
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Customer $customer): array => $customer->only([
                'id', 'name', 'nickname', 'mobile', 'last_login_at', 'status', 'created_at',
            ]))];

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
        $customer = Customer::query()->withCount('serviceClaims')->find($customerId);

        return $customer === null ? [404, '顾客不存在。'] : [200, [
            'customer' => $customer->only(['id', 'name', 'nickname', 'status', 'created_at']),
            'claim_summary' => ['total' => $customer->service_claims_count],
        ]];
    }

    #[Patch('customers/{customerId}', name: 'admin.customer.update')]
    public function update(int $customerId, UpdateCustomerRequest $request): array
    {
        $fields = $request->safe()->only(['name', 'nickname']);
        if ($fields === []) {
            return [422, '请提供要更新的顾客资料。'];
        }

        return DB::transaction(function () use ($request, $customerId, $fields): array {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
            if ($customer === null) {
                return [404, '顾客不存在。'];
            }
            $customer->update($fields);
            AccountManagementAudit::record($request, 'customer.updated', 'customer', $customer->id, [], ['changed_fields' => array_keys($fields)]);

            return [200, ['customer' => $customer->only(['id', 'name', 'nickname', 'status', 'created_at'])]];
        });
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
        return DB::transaction(function () use ($request, $customerId): array {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
            if ($customer === null) {
                return [404, '顾客不存在。'];
            }
            $oldStatus = $customer->status;
            $customer->update(['status' => $request->validated('status')]);
            if ($customer->status === 'disabled') {
                $customer->tokens()->delete();
            }
            AccountManagementAudit::record($request, 'customer.status.updated', 'customer', $customer->id,
                ['status' => $oldStatus], ['status' => $customer->status]);

            return [200, ['customer_id' => $customer->id, 'status' => $customer->status]];
        });
    }
}
