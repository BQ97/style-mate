<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BasicRequest;
use App\Http\Requests\Employee\AcceptInvitationRequest;
use App\Http\Requests\Employee\ApplyMembershipRequest;
use App\Http\Requests\Employee\CreateInvitationRequest;
use App\Http\Requests\Employee\JoinRequestIndexRequest;
use App\Http\Requests\Employee\MemberIndexRequest;
use App\Http\Requests\Shared\RouteParametersRequest;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
#[Middleware('auth:sanctum')]
class MembershipController extends Controller
{
    /**
     * 查询当前员工的门店成员关系或加入申请状态。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership: array<string, mixed>|null, application: array<string, mixed>|null}}
     */
    #[Get('membership', name: 'employee.membership.current')]
    public function current(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 查询当前认证员工的有效成员关系或待审批申请。
        return $this->notImplemented();
    }

    /**
     * 申请加入指定门店，申请时只提交姓名。
     *
     * @param  ApplyMembershipRequest  $request  申请加入的门店编号和申请姓名。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'pending'}}
     */
    #[Post('membership/applications', name: 'employee.membership.apply')]
    public function apply(ApplyMembershipRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验姓名、门店及员工单店约束，并创建待审批申请。
        return $this->notImplemented();
    }

    /**
     * 使用店长邀请加入门店。
     *
     * @param  AcceptInvitationRequest  $request  门店邀请凭证。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, store_id: int, status: 'active'}}
     */
    #[Post('invitations/accept', name: 'employee.membership.accept-invitation')]
    public function acceptInvitation(AcceptInvitationRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验邀请凭证的有效期、撤销及使用状态，并建立成员关系。
        return $this->notImplemented();
    }

    /**
     * 员工主动离开当前门店并撤销门店访问权限。
     *
     * @param  BasicRequest  $request  当前已认证员工请求。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'removed'}}
     */
    #[Delete('membership', name: 'employee.membership.leave')]
    public function leave(BasicRequest $request): array
    {
        $param = $request->validated();

        // TODO: 将当前成员关系更新为离店状态并立即撤销门店访问权限。
        return $this->notImplemented();
    }

    /**
     * 店长查询当前门店员工列表。
     *
     * @param  MemberIndexRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('store/members', name: 'employee.membership.members')]
    public function members(MemberIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限并分页查询当前门店有效成员。
        return $this->notImplemented();
    }

    /**
     * 店长查询当前门店待审批的加入申请。
     *
     * @param  JoinRequestIndexRequest  $request  分页查询参数。
     * @return array{0: int, 1: string}|array{0: int, 1: array{data: list<array<string, mixed>>, pagination: array{current_page: int, per_page: int, total: int, last_page: int}}}
     */
    #[Get('store/join-requests', name: 'employee.membership.join-requests')]
    public function joinRequests(JoinRequestIndexRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限并分页查询当前门店待审批申请。
        return $this->notImplemented();
    }

    /**
     * 店长批准员工加入申请。
     *
     * @param  int  $membershipId  待审批的成员关系编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'active'}}
     */
    #[Post('store/join-requests/{membershipId}/approve', name: 'employee.membership.approve')]
    public function approveJoinRequest(int $membershipId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限、申请归属和状态，并批准申请。
        return $this->notImplemented();
    }

    /**
     * 店长拒绝员工加入申请。
     *
     * @param  int  $membershipId  待拒绝的成员关系编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'rejected'}}
     */
    #[Post('store/join-requests/{membershipId}/reject', name: 'employee.membership.reject')]
    public function rejectJoinRequest(int $membershipId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限、申请归属和状态，并拒绝申请。
        return $this->notImplemented();
    }

    /**
     * 店长创建有期限的门店邀请。
     *
     * @param  CreateInvitationRequest  $request  邀请有效期。
     * @return array{0: int, 1: string}|array{0: int, 1: array{invitation_id: int, token: string, expires_at: string}}
     */
    #[Post('store/invitations', name: 'employee.membership.create-invitation')]
    public function createInvitation(CreateInvitationRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限和有效期，生成不可猜测的邀请凭证并仅存储摘要。
        return $this->notImplemented();
    }

    /**
     * 店长移除当前门店员工。
     *
     * @param  int  $employeeId  要移除的员工编号。
     * @param  RouteParametersRequest  $request  路径参数校验结果。
     * @return array{0: int, 1: string}|array{0: int, 1: array{employee_id: int, status: 'removed'}}
     */
    #[Delete('store/members/{employeeId}', name: 'employee.membership.remove-member')]
    public function removeMember(int $employeeId, RouteParametersRequest $request): array
    {
        $param = $request->validated();

        // TODO: 校验店长权限和成员归属，撤销成员关系且保留历史记录。
        return $this->notImplemented();
    }
}
