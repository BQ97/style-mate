<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\StoreMembership;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreMembershipService
{
    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function createStore(Employee $employee, string $name): array
    {
        return DB::transaction(function () use ($employee, $name): array {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if ($this->hasCurrentMembership($employee)) {
                return [409, '已有有效成员关系或待审批申请。'];
            }

            $store = Store::query()->create([
                'name' => $name,
                'created_by_employee_id' => $employee->id,
                'manager_employee_id' => $employee->id,
            ]);
            $membership = $employee->memberships()->create([
                'store_id' => $store->id,
                'name' => $employee->name ?? $name,
                'status' => 'active',
            ]);
            $employee->role = 'store_manager';
            $employee->save();

            return [200, ['store' => $store->only(['id', 'name']), 'membership_id' => $membership->id, 'role' => 'store_manager']];
        });
    }

    /**
     * @return array{membership: array<string, mixed>|null, application: array<string, mixed>|null}
     */
    public function current(Employee $employee): array
    {
        $current = $employee->memberships()->whereIn('status', ['active', 'pending'])
            ->with('store:id,name,status,manager_employee_id')->latest('id')->first();
        $data = $current === null ? null : [
            ...$current->only(['id', 'store_id', 'name', 'status']),
            'store' => $current->store?->only(['id', 'name']),
            'role' => $this->isManager($employee, $current) ? 'store_manager' : 'employee',
        ];

        return [
            'membership' => $current?->status === 'active' ? $data : null,
            'application' => $current?->status === 'pending' ? $data : null,
        ];
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function apply(Employee $employee, int $storeId, string $name): array
    {
        return DB::transaction(function () use ($employee, $storeId, $name): array {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if ($this->hasCurrentMembership($employee)) {
                return [409, '已有有效成员关系或待审批申请。'];
            }

            $store = Store::query()->whereKey($storeId)->lockForUpdate()->first();

            if ($store === null || $store->status !== 'active') {
                return [422, '所选门店不可用。'];
            }

            $membership = $employee->memberships()->create([
                'store_id' => $storeId,
                'name' => $name,
                'status' => 'pending',
            ]);

            return [200, ['membership_id' => $membership->id, 'status' => 'pending']];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function accept(Employee $employee, string $token): array
    {
        return DB::transaction(function () use ($employee, $token): array {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $invitation = StoreInvitation::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if ($invitation === null || $invitation->revoked_at !== null || $invitation->used_at !== null || $invitation->expires_at->isPast()) {
                return [422, '邀请凭证无效或已失效。'];
            }

            $store = Store::query()->whereKey($invitation->store_id)->lockForUpdate()->first();

            if ($store === null || $store->status !== 'active') {
                return [422, '邀请凭证无效或已失效。'];
            }

            $current = $employee->memberships()->whereIn('status', ['active', 'pending'])->first();

            if ($current !== null && ($current->status === 'active' || $current->store_id !== $invitation->store_id)) {
                return [409, '已有其他有效成员关系或待审批申请。'];
            }

            $membership = $current ?? $employee->memberships()->create([
                'store_id' => $invitation->store_id,
                'name' => $employee->name ?? $employee->nickname ?? '员工',
                'status' => 'active',
            ]);
            $membership->update([
                'status' => 'active',
                'reviewed_by_employee_id' => $invitation->created_by_employee_id,
                'reviewed_at' => now(),
            ]);
            $invitation->update(['used_by_employee_id' => $employee->id, 'used_at' => now()]);

            return [200, ['membership_id' => $membership->id, 'store_id' => $membership->store_id, 'status' => 'active']];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function leave(Employee $employee): array
    {
        return DB::transaction(function () use ($employee): array {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $membership = $employee->memberships()->where('status', 'active')->with('store')->first();

            if ($membership === null) {
                return [404, '当前没有有效门店成员关系。'];
            }

            $store = Store::query()->whereKey($membership->store_id)->lockForUpdate()->first();

            if ($store === null || $store->status !== 'active') {
                return [403, '当前门店不可用。'];
            }

            $membership->setRelation('store', $store);

            if ($this->isManager($employee, $membership)) {
                return [409, '门店创建者须先完成店长交接，不能直接离店。'];
            }

            $membership->update(['status' => 'removed']);

            return [200, ['membership_id' => $membership->id, 'status' => 'removed']];
        });
    }

    public function managerMembership(Employee $employee): ?StoreMembership
    {
        $membership = $employee->memberships()->where('status', 'active')->with('store')->first();

        return $membership !== null && $this->isManager($employee, $membership) ? $membership : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(StoreMembership $manager, array $filters, string $defaultStatus): LengthAwarePaginator
    {
        return StoreMembership::query()->where('store_id', $manager->store_id)
            ->where('status', $filters['status'] ?? $defaultStatus)
            ->with('employee:id,name,nickname,role,status')
            ->orderByDesc('id')->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn(StoreMembership $member): array => [
                ...$member->only(['id', 'store_id', 'employee_id', 'name', 'status', 'reviewed_at', 'created_at']),
                'employee' => $member->employee?->only(['id', 'name', 'nickname', 'role', 'status']),
            ]);
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function decide(StoreMembership $manager, int $membershipId, string $status): array
    {
        return DB::transaction(function () use ($manager, $membershipId, $status): array {
            $membership = StoreMembership::query()->where('store_id', $manager->store_id)
                ->where('status', 'pending')->whereKey($membershipId)->lockForUpdate()->first();

            if ($membership === null) {
                return [404, '待审批申请不存在。'];
            }

            if (Store::query()->whereKey($manager->store_id)->where('status', 'active')->lockForUpdate()->first() === null) {
                return [403, '当前门店不可用。'];
            }

            $membership->update([
                'status' => $status,
                'reviewed_by_employee_id' => $manager->employee_id,
                'reviewed_at' => now(),
            ]);

            return [200, ['membership_id' => $membership->id, 'status' => $status]];
        });
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function invite(StoreMembership $manager, string $expiresAt): array
    {
        return DB::transaction(function () use ($manager, $expiresAt): array {
            if (Store::query()->whereKey($manager->store_id)->where('status', 'active')->lockForUpdate()->first() === null) {
                return [403, '当前门店不可用。'];
            }

            $token = bin2hex(random_bytes(32));
            $invitation = StoreInvitation::query()->create([
                'store_id' => $manager->store_id,
                'created_by_employee_id' => $manager->employee_id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);

            return [200, ['invitation_id' => $invitation->id, 'token' => $token, 'expires_at' => $invitation->expires_at->toISOString()]];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function remove(StoreMembership $manager, int $employeeId): array
    {
        return DB::transaction(function () use ($manager, $employeeId): array {
            $membership = StoreMembership::query()->where('store_id', $manager->store_id)
                ->where('employee_id', $employeeId)->where('status', 'active')->lockForUpdate()->first();

            if ($membership === null) {
                return [404, '门店成员不存在。'];
            }

            if (Store::query()->whereKey($manager->store_id)->where('status', 'active')->lockForUpdate()->first() === null) {
                return [403, '当前门店不可用。'];
            }

            if ($membership->employee_id === $manager->employee_id) {
                return [409, '不能移除当前门店的唯一店长。'];
            }

            $membership->update(['status' => 'removed']);

            return [200, ['employee_id' => $employeeId, 'status' => 'removed']];
        });
    }

    /**
     * @return array{0: int, 1: string|array<string, mixed>}
     */
    public function transferManager(StoreMembership $manager, int $employeeId): array
    {
        return DB::transaction(function () use ($manager, $employeeId): array {
            $store = Store::query()->whereKey($manager->store_id)->lockForUpdate()->firstOrFail();

            if ($store->status !== 'active' || $store->manager_employee_id !== $manager->employee_id || $employeeId === $manager->employee_id) {
                return [409, '店长身份已变化或不能交接给本人。'];
            }

            $successor = StoreMembership::query()->where('store_id', $store->id)
                ->where('employee_id', $employeeId)->where('status', 'active')->first();

            if ($successor === null || $successor->employee?->status !== 'active') {
                return [404, '目标员工不是本店有效成员。'];
            }

            $previous = Employee::query()->findOrFail($manager->employee_id);
            $next = Employee::query()->findOrFail($employeeId);
            $store->manager_employee_id = $employeeId;
            $store->save();
            $previous->role = 'employee';
            $previous->save();
            $next->role = 'store_manager';
            $next->save();

            return [200, ['store_id' => $store->id, 'manager_employee_id' => $employeeId]];
        }, attempts: 3);
    }

    private function hasCurrentMembership(Employee $employee): bool
    {
        return $employee->memberships()->whereIn('status', ['active', 'pending'])->exists();
    }

    private function isManager(Employee $employee, StoreMembership $membership): bool
    {
        return Gate::forUser($employee)->allows('manage', $membership);
    }
}
