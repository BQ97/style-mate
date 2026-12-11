import { beforeEach, describe, expect, it, vi } from 'vitest'
import { http } from '@/http/http'
import {
  acceptStoreInvitation,
  applyForMembership,
  approveJoinRequest,
  createStoreInvitation,
  getEmployeeMembership,
  getEmployeeProfile,
  getStoreJoinRequests,
  getStoreMembers,
  leaveCurrentStore,
  rejectJoinRequest,
  removeStoreMember,
  updateEmployeeProfile,
} from './membership'

vi.mock('@/http/http', () => ({
  http: Object.assign(vi.fn(), {
    get: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
  }),
}))

beforeEach(() => {
  vi.clearAllMocks()
})

describe('员工身份与门店成员 API 契约', () => {
  it('使用实际员工身份、资料和成员关系端点', () => {
    getEmployeeMembership()
    getEmployeeProfile()
    updateEmployeeProfile({ name: '姓名', nickname: '昵称' })

    expect(http.get).toHaveBeenNthCalledWith(1, '/employee/membership')
    expect(http.get).toHaveBeenNthCalledWith(2, '/employee/system/profile')
    expect(http).toHaveBeenCalledWith({
      url: '/employee/system/profile',
      method: 'PATCH',
      data: { name: '姓名', nickname: '昵称' },
    })
  })

  it('按服务端契约提交申请、邀请接受和离店操作', () => {
    applyForMembership({ store_id: 7, name: '申请人' })
    acceptStoreInvitation('a'.repeat(64))
    leaveCurrentStore()

    expect(http.post).toHaveBeenNthCalledWith(1, '/employee/membership/applications', { store_id: 7, name: '申请人' })
    expect(http.post).toHaveBeenNthCalledWith(2, '/employee/invitations/accept', { token: 'a'.repeat(64) })
    expect(http.delete).toHaveBeenCalledWith('/employee/membership')
  })

  it('按当前门店分页读取成员/申请并使用服务端审批路径', () => {
    getStoreMembers({ current_page: 2, per_page: 50 })
    getStoreJoinRequests({ current_page: 1, per_page: 50 })
    approveJoinRequest(11)
    rejectJoinRequest(12)
    removeStoreMember(23)

    expect(http.get).toHaveBeenNthCalledWith(1, '/employee/store/members', { current_page: 2, per_page: 50 })
    expect(http.get).toHaveBeenNthCalledWith(2, '/employee/store/join-requests', { current_page: 1, per_page: 50 })
    expect(http.post).toHaveBeenCalledWith('/employee/store/join-requests/11/approve')
    expect(http.post).toHaveBeenCalledWith('/employee/store/join-requests/12/reject')
    expect(http.delete).toHaveBeenCalledWith('/employee/store/members/23')
  })

  it('邀请必须显式提交服务端要求的失效时间', () => {
    const expiresAt = '2026-12-12T12:00:00.000Z'
    createStoreInvitation(expiresAt)

    expect(http.post).toHaveBeenCalledWith('/employee/store/invitations', { expires_at: expiresAt })
  })
})
