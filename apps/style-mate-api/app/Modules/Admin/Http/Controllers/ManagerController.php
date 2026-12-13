<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateManagerRequest;
use App\Http\Requests\Admin\ManagerIndexRequest;
use App\Http\Requests\Admin\UpdateManagerRequest;
use App\Http\Requests\Admin\UpdateManagerStatusRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Models\Manager;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class ManagerController extends Controller
{
    /**
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('managers', name: 'admin.manager.index')]
    public function index(ManagerIndexRequest $request): array
    {
        $filters = $request->validated();
        $query = Manager::query();

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (isset($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('nickname', 'like', '%'.$keyword.'%')
                ->orWhere('email', 'like', '%'.$keyword.'%')
                ->orWhere('mobile', 'like', '%'.$keyword.'%'));
        }

        return [200, $query->orderByDesc('id')
            ->paginate(perPage: $filters['per_page'], page: $filters['current_page'] ?? 1)
            ->through(fn (Manager $manager): array => $manager->only([
                'id', 'name', 'nickname', 'mobile', 'email', 'role', 'status', 'last_login_at', 'created_at',
            ]))];
    }

    /**
     * @return array{0: int, 1: string}|array{0: int, 1: array{manager: array<string, mixed>}}
     */
    #[Get('managers/{managerId}', name: 'admin.manager.show')]
    public function show(int $managerId, RouteParametersRequest $request): array
    {
        $manager = Manager::query()->find($managerId);

        return $manager === null ? [404, '管理员不存在。'] : [200, [
            'manager' => $manager->only([
                'id', 'name', 'nickname', 'mobile', 'email', 'role', 'status', 'last_login_at', 'created_at',
            ]),
        ]];
    }

    /**
     * @return array{0: int, 1: string}|array{0: int, 1: array{manager: array<string, mixed>}}
     */
    #[Post('managers', name: 'admin.manager.store')]
    public function store(CreateManagerRequest $request): array
    {
        return DB::transaction(function () use ($request): array {
            $manager = Manager::query()->create([
                ...$request->safe()->only(['name', 'nickname', 'email', 'mobile', 'password']),
                'role' => $request->validated('role') ?? 'super_admin',
                'status' => 'active',
            ]);

            AccountManagementAudit::record(
                $request,
                'manager.created',
                'manager',
                $manager->id,
                [],
                ['email' => $manager->email, 'role' => $manager->role, 'status' => $manager->status],
            );

            return [200, ['manager' => $this->payload($manager)]];
        });
    }

    /**
     * @return array{0: int, 1: string}|array{0: int, 1: array{manager: array<string, mixed>}}
     */
    #[Patch('managers/{managerId}', name: 'admin.manager.update')]
    public function update(int $managerId, UpdateManagerRequest $request): array
    {
        $fields = $request->safe()->only(['name', 'nickname', 'email', 'mobile', 'role']);
        $password = $request->validated('password');

        if ($fields === [] && $password === null) {
            return [422, '请提供要更新的管理员资料。'];
        }

        return DB::transaction(function () use ($request, $managerId, $fields, $password): array {
            $manager = Manager::query()->whereKey($managerId)->lockForUpdate()->first();
            if ($manager === null) {
                return [404, '管理员不存在。'];
            }

            $old = $manager->only(['name', 'nickname', 'mobile', 'email', 'role']);
            $manager->fill($fields);
            if ($password !== null) {
                $manager->password = Hash::make($password);
            }
            $manager->save();

            if ($password !== null) {
                $manager->tokens()->delete();
            }

            $changedFields = array_keys($fields);
            if ($password !== null) {
                $changedFields[] = 'password';
            }
            AccountManagementAudit::record(
                $request,
                'manager.updated',
                'manager',
                $manager->id,
                $old,
                ['changed_fields' => $changedFields],
            );

            return [200, ['manager' => $this->payload($manager)]];
        }, attempts: 3);
    }

    /**
     * @return array{0: int, 1: string}|array{0: int, 1: array{manager_id: int, status: 'active'|'disabled'}>
     */
    #[Patch('managers/{managerId}/status', name: 'admin.manager.update-status')]
    public function updateStatus(int $managerId, UpdateManagerStatusRequest $request): array
    {
        return DB::transaction(function () use ($request, $managerId): array {
            $manager = Manager::query()->whereKey($managerId)->lockForUpdate()->first();
            if ($manager === null) {
                return [404, '管理员不存在。'];
            }

            if ((int) $request->user()->id === $manager->id && $request->validated('status') === 'disabled') {
                return [409, '不能禁用当前登录管理员。'];
            }

            if ($request->validated('status') === 'disabled') {
                $activeSuperAdmins = Manager::query()
                    ->where('role', 'super_admin')
                    ->where('status', 'active')
                    ->count();
                if ($manager->role === 'super_admin' && $activeSuperAdmins <= 1) {
                    return [409, '不能禁用最后一个启用的超级管理员。'];
                }
            }

            $oldStatus = $manager->status;
            $manager->update(['status' => $request->validated('status')]);
            if ($manager->status === 'disabled') {
                $manager->tokens()->delete();
            }

            AccountManagementAudit::record(
                $request,
                'manager.status.updated',
                'manager',
                $manager->id,
                ['status' => $oldStatus],
                ['status' => $manager->status],
            );

            return [200, ['manager_id' => $manager->id, 'status' => $manager->status]];
        });
    }

    /**
     * @return array{0: int, 1: string}|array{0: int, 1: array{deleted: true, manager_id: int}>
     */
    #[Delete('managers/{managerId}', name: 'admin.manager.destroy')]
    public function destroy(int $managerId, RouteParametersRequest $request): array
    {
        return DB::transaction(function () use ($request, $managerId): array {
            $manager = Manager::query()->whereKey($managerId)->lockForUpdate()->first();
            if ($manager === null) {
                return [404, '管理员不存在。'];
            }

            if ((int) $request->user()->id === $manager->id) {
                return [409, '不能删除当前登录管理员。'];
            }

            $activeSuperAdmins = Manager::query()
                ->where('role', 'super_admin')
                ->where('status', 'active')
                ->count();
            if ($manager->role === 'super_admin' && $activeSuperAdmins <= 1) {
                return [409, '不能删除最后一个启用的超级管理员。'];
            }

            $old = $manager->only(['name', 'nickname', 'mobile', 'email', 'role', 'status']);
            $manager->tokens()->delete();
            $manager->delete();

            AccountManagementAudit::record(
                $request,
                'manager.deleted',
                'manager',
                $managerId,
                $old,
                [],
            );

            return [200, ['deleted' => true, 'manager_id' => $managerId]];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Manager $manager): array
    {
        return $manager->only([
            'id', 'name', 'nickname', 'mobile', 'email', 'role', 'status', 'last_login_at', 'created_at',
        ]);
    }
}
