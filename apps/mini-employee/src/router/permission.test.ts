import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getEmployeeMembership, getEmployeeProfile } from '@/api/membership'
import { useBranchStore, useTokenStore } from '@/store'
import { permission } from './permission'

vi.mock('@/api/membership', () => ({
  getEmployeeMembership: vi.fn(),
  getEmployeeProfile: vi.fn(),
}))

type Guard = (to: { path: string }) => Promise<unknown>

function installGuard() {
  let guard: Guard = async () => true
  permission.install({
    beforeEach: (registeredGuard: Guard) => {
      guard = registeredGuard
    },
  })
  return guard
}

beforeEach(() => {
  vi.mocked(getEmployeeMembership).mockReset()
  vi.mocked(getEmployeeProfile).mockReset()
})

describe('h5 页面身份恢复守卫', () => {
  it('访客直达受保护业务页时在 H5 路由确认前跳转登录页', async () => {
    const guard = installGuard()

    await expect(guard({ path: '/pages/wardrobe/add' })).resolves.toBe('/pages/login/index')
    expect(getEmployeeMembership).not.toHaveBeenCalled()
  })

  it('访客仍可查看登录、说明、工作台、衣橱列表和个人页', async () => {
    const guard = installGuard()

    for (const path of ['/pages/login/index', '/pages/help/index', '/pages/index/index', '/pages/wardrobe/index', '/pages/me/me'])
      await expect(guard({ path })).resolves.toBe(true)
    expect(getEmployeeMembership).not.toHaveBeenCalled()
  })

  it('直达业务页时先恢复服务端成员，再允许有效员工进入', async () => {
    useTokenStore().setTokenInfo({ token: 'persisted-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 20,
        store_id: 8,
        name: '员工',
        status: 'active',
        role: 'employee',
        store: { id: 8, name: '当前门店' },
      },
      application: null,
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 5, name: '员工', nickname: null, mobile: null },
      store: { id: 8, name: '当前门店' },
    })
    const guard = installGuard()

    await expect(guard({ path: '/pages/outfit/editor' })).resolves.toBe(true)
    expect(useBranchStore().currentBranch?.id).toBe('8')
  })

  it('无有效成员关系时在 H5 路由确认前跳转成员状态页', async () => {
    useTokenStore().setTokenInfo({ token: 'persisted-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({ membership: null, application: null })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 5, name: '员工', nickname: null, mobile: null },
      store: null,
    })
    const guard = installGuard()

    await expect(guard({ path: '/pages/wardrobe/index' })).resolves.toBe('/pages/membership/index')
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('普通员工直接访问店长管理页时被拒绝', async () => {
    useTokenStore().setTokenInfo({ token: 'persisted-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 20,
        store_id: 8,
        name: '员工',
        status: 'active',
        role: 'employee',
        store: { id: 8, name: '当前门店' },
      },
      application: null,
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 5, name: '员工', nickname: null, mobile: null },
      store: { id: 8, name: '当前门店' },
    })
    const guard = installGuard()

    await expect(guard({ path: '/pages/membership/manage' })).resolves.toBe('/pages/me/me')
  })
})
