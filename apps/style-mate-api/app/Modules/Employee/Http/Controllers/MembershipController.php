<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\AcceptInvitationRequest;
use App\Http\Requests\Employee\ApplyMembershipRequest;
use App\Http\Requests\Employee\CreateInvitationRequest;
use App\Http\Requests\Employee\CreateStoreRequest;
use App\Http\Requests\Employee\JoinRequestIndexRequest;
use App\Http\Requests\Employee\MemberIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;
use App\Support\StoreMembershipService;
use Illuminate\Pagination\LengthAwarePaginator;

#[RouteGroup('employee')]
#[Middleware(['auth:sanctum', 'employee'])]
class MembershipController extends Controller
{
    #[Post('store/manager-transfer/{employeeId}', name: 'employee.membership.manager-transfer')]
    public function transferManager(int $employeeId, RouteParametersRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : $memberships->transferManager($manager, $employeeId);
    }

    #[Post('stores', name: 'employee.store.create')]
    public function createStore(CreateStoreRequest $request, StoreMembershipService $memberships): array
    {
        return $memberships->createStore($request->user(), $request->validated('name'));
    }

    /**
     * 查询当前员工的门店成员关系或加入申请状态。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership: array<string, mixed>|null, application: array<string, mixed>|null}}
     */
    #[Get('membership', name: 'employee.membership.current')]
    public function current(BasicRequest $request, StoreMembershipService $memberships): array
    {
        return [200, $memberships->current($request->user())];
    }

    /**
     * 申请加入指定门店，申请时只提交姓名。
     *
     * @param  ApplyMembershipRequest  $request  申请加入的门店编号和申请姓名。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'pending'}}
     */
    #[Post('membership/applications', name: 'employee.membership.apply')]
    public function apply(ApplyMembershipRequest $request, StoreMembershipService $memberships): array
    {
        $input = $request->validated();

        return $memberships->apply($request->user(), $input['store_id'], $input['name']);
    }

    /**
     * 使用店长邀请加入门店。
     *
     * @param  AcceptInvitationRequest  $request  门店邀请凭证。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, store_id: int, status: 'active'}}
     */
    #[Post('invitations/accept', name: 'employee.membership.accept-invitation')]
    public function acceptInvitation(AcceptInvitationRequest $request, StoreMembershipService $memberships): array
    {
        return $memberships->accept($request->user(), $request->validated('token'));
    }

    /**
     * 员工主动离开当前门店并撤销门店访问权限。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'removed'}}
     */
    #[Delete('membership', name: 'employee.membership.leave')]
    public function leave(BasicRequest $request, StoreMembershipService $memberships): array
    {
        return $memberships->leave($request->user());
    }

    /**
     * 店长查询当前门店员工列表。
     *
     * @param  MemberIndexRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('store/members', name: 'employee.membership.members')]
    public function members(MemberIndexRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : [200, $memberships->page($manager, $request->validated(), 'active')];
    }

    /**
     * 店长查询当前门店待审批的加入申请。
     *
     * @param  JoinRequestIndexRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}
     */
    #[Get('store/join-requests', name: 'employee.membership.join-requests')]
    public function joinRequests(JoinRequestIndexRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : [200, $memberships->page($manager, $request->validated(), 'pending')];
    }

    /**
     * 店长批准员工加入申请。
     *
     * @param  int  $membershipId  待审批的成员关系编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'active'}}
     */
    #[Post('store/join-requests/{membershipId}/approve', name: 'employee.membership.approve')]
    public function approveJoinRequest(int $membershipId, RouteParametersRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : $memberships->decide($manager, $membershipId, 'active');
    }

    /**
     * 店长拒绝员工加入申请。
     *
     * @param  int  $membershipId  待拒绝的成员关系编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'rejected'}}
     */
    #[Post('store/join-requests/{membershipId}/reject', name: 'employee.membership.reject')]
    public function rejectJoinRequest(int $membershipId, RouteParametersRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : $memberships->decide($manager, $membershipId, 'rejected');
    }

    /**
     * 店长创建有期限的门店邀请。
     *
     * @param  CreateInvitationRequest  $request  邀请有效期。
     * @return array{0: int, 1: string}|array{0: int, 1: array{invitation_id: int, token: string, expires_at: string}}
     */
    #[Post('store/invitations', name: 'employee.membership.create-invitation')]
    public function createInvitation(CreateInvitationRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : $memberships->invite($manager, $request->validated('expires_at'));
    }

    /**
     * 店长移除当前门店员工。
     *
     * @param  int  $employeeId  要移除的员工编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee_id: int, status: 'removed'}}
     */
    #[Delete('store/members/{employeeId}', name: 'employee.membership.remove-member')]
    public function removeMember(int $employeeId, RouteParametersRequest $request, StoreMembershipService $memberships): array
    {
        $manager = $memberships->managerMembership($request->user());

        return $manager === null ? [403, '仅当前门店店长可操作。']
            : $memberships->remove($manager, $employeeId);
    }
}
