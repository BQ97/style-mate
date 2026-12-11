<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Store;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class StoreController extends Controller
{
    /**
     * 分页查询门店，并支持按关键词筛选。
     *
     * @param  StoreIndexRequest  $request  分页参数及可选的门店名称关键词。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('stores', name: 'admin.store.index')]
    public function index(StoreIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = Store::query()->withCount(['memberships as active_members_count' => fn ($query) => $query->where('status', 'active')]);

        if (isset($filters['keyword'])) {
            $query->where('name', 'like', '%'.$filters['keyword'].'%');
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Store $store): array => $store->only([
                'id', 'name', 'created_by_employee_id', 'active_members_count', 'created_at',
            ]))];

    }

    /**
     * 查询门店详情及成员状态汇总。
     *
     * @param  int  $storeId  要查询的门店编号。
     * @param  RouteParametersRequest  $request  已校验的路径参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{store: array<string, mixed>, membership_summary: array<string, int>}}
     */
    #[Get('stores/{storeId}', name: 'admin.store.show')]
    public function show(int $storeId, RouteParametersRequest $request): array
    {
        $store = Store::query()->find($storeId);

        if ($store === null) {
            return [404, '门店不存在。'];
        }

        $counts = $store->memberships()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [200, [
            'store' => $store->only(['id', 'name', 'created_by_employee_id', 'created_at']),
            'membership_summary' => [
                'active' => (int) ($counts['active'] ?? 0),
                'pending' => (int) ($counts['pending'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'removed' => (int) ($counts['removed'] ?? 0),
            ],
        ]];
    }
}
