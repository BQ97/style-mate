import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getEmployeeMembership, getEmployeeProfile } from '@/api/membership'
import { useBranchStore, useTokenStore } from '@/store'
import { getAccessRedirect, requireBusinessAccess, resolveAccessRedirect } from './access'

vi.mock('@/api/membership', () => ({
  getEmployeeMembership: vi.fn(),
  getEmployeeProfile: vi.fn(),
}))

beforeEach(() => {
  vi.mocked(getEmployeeMembership).mockReset()
  vi.mocked(getEmployeeProfile).mockReset()
})

describe('访客浏览与业务权限', () => {
  it('访客可浏览三栏与说明，店长管理页要求登录', () => {
    for (const path of ['/pages/index/index', '/pages/wardrobe/index', '/pages/me/me', '/pages/help/index', '/pages/outfit/editor'])
      expect(getAccessRedirect(path, false, false)).toBe('')
    expect(getAccessRedirect('/pages/membership/manage', false, false)).toBe('/pages/login/index')
    expect(getAccessRedirect('/pages/outfit/editor', false, false)).toBe('')
    expect(getAccessRedirect('/pages/outfit/editor', true, false)).toBe('/pages/membership/index')
    expect(getAccessRedirect('/pages/membership/manage', true, true, 'employee')).toBe('/pages/me/me')
  })

  it('访客触发业务动作时进入登录页', () => {
    expect(requireBusinessAccess()).toBe(false)
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/login/index' })
  })

  it('已登录但无门店时进入成员状态页', () => {
    useTokenStore().setTokenInfo({ token: 'test-token' })
    expect(requireBusinessAccess()).toBe(false)
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/membership/index' })
  })

  it('本地门店缓存未经过服务端恢复时不允许业务动作', () => {
    useTokenStore().setTokenInfo({ token: 'test-token' })
    useBranchStore().setCurrentBranch({ id: '1', name: '测试门店' })
    expect(requireBusinessAccess()).toBe(false)
    expect(vi.mocked(uni.navigateTo)).toHaveBeenCalledWith({ url: '/pages/membership/index' })
  })

  it('已从服务端恢复身份后允许业务动作', async () => {
    const tokenStore = useTokenStore()
    tokenStore.setTokenInfo({ token: 'test-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 2,
        store_id: 1,
        name: '员工',
        status: 'active',
        role: 'employee',
        store: { id: 1, name: '测试门店' },
      },
      application: null,
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: { id: 1, name: '测试门店' },
    })
    await tokenStore.restoreEmployeeContext()

    expect(requireBusinessAccess()).toBe(true)
    expect(vi.mocked(uni.navigateTo)).not.toHaveBeenCalled()
  })

  it('受保护页面先等待身份恢复，只有服务端有效成员才放行', async () => {
    const tokenStore = useTokenStore()
    tokenStore.setTokenInfo({ token: 'test-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({ membership: null, application: null })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await expect(resolveAccessRedirect('/pages/wardrobe/detail')).resolves.toBe('/pages/membership/index')
    expect(getEmployeeMembership).toHaveBeenCalledTimes(1)
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('受保护页面恢复失败时不使用之前的门店', async () => {
    const tokenStore = useTokenStore()
    tokenStore.setTokenInfo({ token: 'test-token' })
    useBranchStore().setCurrentBranch({ id: 'old-store', name: '旧门店' })
    vi.mocked(getEmployeeMembership).mockRejectedValue({ type: 'network', message: 'offline' })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await expect(resolveAccessRedirect('/pages/wardrobe/detail')).resolves.toBe('/pages/membership/index')
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('无令牌访客访问布局页时清掉残留门店状态但仍允许浏览', async () => {
    useBranchStore().setCurrentBranch({ id: 'old-store', name: '旧门店' })

    await expect(resolveAccessRedirect('/pages/wardrobe/index')).resolves.toBe('')

    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('已过期令牌不会在个人页暴露残留门店', async () => {
    useTokenStore().setTokenInfo({ token: 'expired-token', expiresIn: -1 })
    useBranchStore().setCurrentBranch({ id: 'old-store', name: '旧门店' })

    await expect(resolveAccessRedirect('/pages/me/me')).resolves.toBe('')

    expect(useBranchStore().currentBranch).toBeNull()
  })
})
