<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateStoreRequest;
use App\Http\Requests\Admin\StoreIndexRequest;
use App\Http\Requests\Admin\UpdateStoreRequest;
use App\Http\Requests\Admin\UpdateStoreStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreMembership;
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
        $query = Store::query()
            ->with('managerEmployee:id,name,mobile')
            ->with('subscription:id,store_id,plan_snapshot,expires_at')
            ->withCount(['memberships as active_members_count' => fn ($query) => $query->where('status', 'active')]);

        if (isset($filters['keyword'])) {
            $query->where('name', 'like', '%'.$filters['keyword'].'%');
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Store $store): array => [
                ...$store->only([
                    'id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'active_members_count', 'created_at',
                ]),
                'manager' => $this->managerPayload($store),
                'subscription' => $store->subscription === null ? null : [
                    'plan' => $store->subscription->plan_snapshot['name'] ?? null,
                    'expires_at' => $store->subscription->expires_at->toISOString(),
                ],
            ])];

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
        $store = Store::query()->with('managerEmployee:id,name,mobile')->find($storeId);

        if ($store === null) {
            return [404, '门店不存在。'];
        }

        $counts = $store->memberships()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [200, [
            'store' => [
                ...$store->only(['id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at']),
                'manager' => $this->managerPayload($store),
            ],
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

            $managerName = $request->validated('manager_name');
            $managerMobile = $request->validated('manager_mobile');
            if ($managerName !== null || $managerMobile !== null) {
                $syncError = $this->syncManager($store, $managerName, $managerMobile);
                if ($syncError !== null) {
                    abort(409, $syncError);
                }
            }

            $store->refresh();

            DB::table('admin_audit_logs')->insert([
                'manager_id' => $request->user()->id,
                'action' => 'store.create',
                'subject_type' => 'store',
                'subject_id' => (string) $store->id,
                'new_values' => json_encode([
                    'name' => $store->name,
                    'status' => $store->status,
                    'manager_employee_id' => $store->manager_employee_id,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            $store->load('managerEmployee:id,name,mobile');

            return [200, ['store' => [
                ...$store->only(['id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at']),
                'manager' => $this->managerPayload($store),
            ]]];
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
            $oldManagerId = $store->manager_employee_id;
            $newName = $request->validated('name');
            $nameChanged = false;
            if ($newName !== null) {
                $store->name = $newName;
                $nameChanged = $store->isDirty('name');
            }

            if ($nameChanged) {
                $store->save();
            }

            $managerFieldsProvided = $request->hasAny(['manager_name', 'manager_mobile']);
            if ($managerFieldsProvided) {
                $managerName = $request->validated('manager_name');
                $managerMobile = $request->validated('manager_mobile');
                $syncError = $this->syncManager($store, $managerName, $managerMobile);
                if ($syncError !== null) {
                    abort(409, $syncError);
                }
            }

            if ($nameChanged || $store->manager_employee_id !== $oldManagerId) {
                $oldValues = [];
                $newValues = [];
                if ($store->name !== $oldName) {
                    $oldValues['name'] = $oldName;
                    $newValues['name'] = $store->name;
                }
                if ($store->manager_employee_id !== $oldManagerId) {
                    $oldValues['manager_employee_id'] = $oldManagerId;
                    $newValues['manager_employee_id'] = $store->manager_employee_id;
                }
                DB::table('admin_audit_logs')->insert([
                    'manager_id' => $request->user()->id,
                    'action' => 'store.update',
                    'subject_type' => 'store',
                    'subject_id' => (string) $store->id,
                    'old_values' => json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'new_values' => json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            $store->load('managerEmployee:id,name,mobile');

            return [200, ['store' => [
                ...$store->only(['id', 'name', 'status', 'created_by_employee_id', 'created_by_manager_id', 'manager_employee_id', 'created_at']),
                'manager' => $this->managerPayload($store),
            ]]];
        });
    }

    private function syncManager(Store $store, ?string $managerName, ?string $managerMobile): ?string
    {
        $oldManagerId = $store->manager_employee_id;

        if ($managerName === null && $managerMobile === null) {
            if ($oldManagerId !== null) {
                Employee::query()->whereKey($oldManagerId)->update(['role' => 'employee']);
                $store->manager_employee_id = null;
                $store->save();
            }

            return null;
        }

        $employee = Employee::query()->where('mobile', $managerMobile)->lockForUpdate()->first();
        if ($employee === null) {
            if ($oldManagerId !== null) {
                $employee = Employee::query()->whereKey($oldManagerId)->lockForUpdate()->first();
                if ($employee === null) {
                    return '原店长员工账号不存在。';
                }
                if ($employee->status !== 'active') {
                    return '店长必须是启用的有效员工。';
                }
                $employee->name = $managerName;
                $employee->mobile = $managerMobile;
                $employee->role = 'store_manager';
                $employee->save();
            } else {
                $employee = Employee::query()->create([
                    'name' => $managerName,
                    'mobile' => $managerMobile,
                    'role' => 'store_manager',
                    'status' => 'active',
                ]);
            }
        } else {
            if ($employee->status !== 'active') {
                return '店长必须是启用的有效员工。';
            }

            $currentMembership = $employee->memberships()
                ->whereIn('status', ['active', 'pending'])
                ->lockForUpdate()
                ->first();
            if ($currentMembership !== null && (int) $currentMembership->store_id !== (int) $store->id) {
                return '该手机号对应员工已属于其他门店或正在申请加入门店。';
            }

            $managedStore = Store::query()
                ->where('manager_employee_id', $employee->id)
                ->where('id', '!=', $store->id)
                ->lockForUpdate()
                ->first();
            if ($managedStore !== null) {
                return '该手机号对应员工已是其他门店店长。';
            }

            $employee->name = $managerName;
            $employee->role = 'store_manager';
            $employee->save();
        }

        $membership = $employee->memberships()
            ->where('store_id', $store->id)
            ->whereIn('status', ['active', 'pending'])
            ->lockForUpdate()
            ->first();

        if ($membership === null) {
            StoreMembership::query()->create([
                'store_id' => $store->id,
                'employee_id' => $employee->id,
                'name' => $managerName,
                'status' => 'active',
            ]);
        } else {
            $membership->name = $managerName;
            $membership->status = 'active';
            $membership->save();
        }

        if ($oldManagerId !== null && (int) $oldManagerId !== (int) $employee->id) {
            Employee::query()->whereKey($oldManagerId)->update(['role' => 'employee']);
        }

        $store->manager_employee_id = $employee->id;
        $store->save();

        return null;
    }

    /**
     * @return array{name: string|null, mobile: string|null}|null
     */
    private function managerPayload(Store $store): ?array
    {
        $manager = $store->managerEmployee;

        return $manager === null ? null : [
            'name' => $manager->name,
            'mobile' => $manager->mobile,
        ];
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
