<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateStoreRequest;
use App\Http\Requests\Admin\StoreIndexRequest;
use App\Http\Requests\Admin\UpdateStoreRequest;
use App\Http\Requests\Admin\UpdateStoreStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Store;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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
                'id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'active_members_count', 'created_at',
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
            'store' => $store->only(['id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at']),
            'membership_summary' => [
                'active' => (int) ($counts['active'] ?? 0),
                'pending' => (int) ($counts['pending'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'removed' => (int) ($counts['removed'] ?? 0),
            ],
        ]];
    }

    /**
     * @return array{0: int, 1: array{store: array<string, mixed>}}
     */
    #[Post('stores', name: 'admin.store.create')]
    public function create(CreateStoreRequest $request): array
    {
        return DB::transaction(function () use ($request): array {
            $store = Store::query()->create([
                'name' => $request->validated('name'),
                'created_by_manager_id' => $request->user()->id,
            ]);
            $store->refresh();

            DB::table('admin_audit_logs')->insert([
                'manager_id' => $request->user()->id,
                'action' => 'store.create',
                'subject_type' => 'store',
                'subject_id' => (string) $store->id,
                'new_values' => json_encode(['name' => $store->name, 'status' => $store->status], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            return [200, ['store' => $store->only([
                'id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at',
            ])]];
        });
    }

    /**
     * 更新门店名称，保留原有成员及业务关联。
     *
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    #[Patch('stores/{storeId}', name: 'admin.store.update')]
    public function update(int $storeId, UpdateStoreRequest $request): array
    {
        return DB::transaction(function () use ($storeId, $request): array {
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->first();

            if ($store === null) {
                return [404, '门店不存在。'];
            }

            $oldName = $store->name;
            $store->name = $request->validated('name');

            if ($store->isDirty('name')) {
                $store->save();
                DB::table('admin_audit_logs')->insert([
                    'manager_id' => $request->user()->id,
                    'action' => 'store.update',
                    'subject_type' => 'store',
                    'subject_id' => (string) $store->id,
                    'old_values' => json_encode(['name' => $oldName], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'new_values' => json_encode(['name' => $store->name], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            return [200, ['store' => $store->only(['id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at'])]];
        });
    }

    /**
     * @return array{0: int, 1: string|array{store_id: int, status: string}}
     */
    #[Patch('stores/{storeId}/status', name: 'admin.store.update-status')]
    public function updateStatus(int $storeId, UpdateStoreStatusRequest $request): array
    {
        return DB::transaction(function () use ($storeId, $request): array {
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->first();

            if ($store === null) {
                return [404, '门店不存在。'];
            }

            $oldStatus = $store->status;
            $store->status = $request->validated('status');

            if ($store->isDirty('status')) {
                $store->save();
                DB::table('admin_audit_logs')->insert([
                    'manager_id' => $request->user()->id,
                    'action' => 'store.update_status',
                    'subject_type' => 'store',
                    'subject_id' => (string) $store->id,
                    'old_values' => json_encode(['status' => $oldStatus], JSON_THROW_ON_ERROR),
                    'new_values' => json_encode(['status' => $store->status], JSON_THROW_ON_ERROR),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            return [200, ['store_id' => $store->id, 'status' => $store->status]];
        });
    }
}
