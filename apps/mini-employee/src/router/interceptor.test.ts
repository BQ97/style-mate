import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/api/membership', () => ({
  getEmployeeMembership: vi.fn(),
  getEmployeeProfile: vi.fn(),
}))

beforeEach(() => {
  vi.resetModules()
})

async function invoke(url: string, authenticated = false, member = false) {
  const { useTokenStore, useBranchStore } = await import('@/store')
  if (authenticated) {
    useTokenStore().setTokenInfo({ token: 'test-token' })
  }
  if (member) {
    const membershipApi = await import('@/api/membership')
    vi.mocked(membershipApi.getEmployeeMembership).mockResolvedValue({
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
    vi.mocked(membershipApi.getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: { id: 1, name: '测试门店' },
    })
    await useTokenStore().refreshEmployeeContext()
  }
  else if (authenticated) {
    useBranchStore().setCurrentBranch({ id: 'old-store', name: '旧门店' })
  }
  const { navigateToInterceptor } = await import('./interceptor')
  return navigateToInterceptor.invoke({ url })
}

describe('员工端页面访问', () => {
  it('访客可直达工作台、衣橱列表和个人页浏览模式', async () => {
    for (const path of ['/pages/index/index', '/pages/wardrobe/index', '/pages/me/me'])
      expect(await invoke(path)).not.toBe(false)
    expect(uni.reLaunch).not.toHaveBeenCalledWith({ url: '/pages/login/index' })
  })

  it('访客直达受保护业务页时转到登录页', async () => {
    expect(await invoke('/pages/wardrobe/add')).toBe(false)
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/login/index' })
  })

  it('登录页允许未登录访问', async () => {
    expect(await invoke('/pages/login/index')).not.toBe(false)
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })

  it('访客可访问说明页', async () => {
    expect(await invoke('/pages/help/index')).not.toBe(false)
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })

  it('已登录但无门店时仍可查看个人页和成员状态', async () => {
    expect(await invoke('/pages/me/me', true)).not.toBe(false)
    expect(await invoke('/pages/membership/index', true)).not.toBe(false)
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })

  it('已核验门店时允许打开搭配页', async () => {
    expect(await invoke('/pages/outfit/editor', true, true)).not.toBe(false)
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })

  it('首次直达受保护页时先阻断原路由，恢复有效门店后再打开目标页', async () => {
    const membershipApi = await import('@/api/membership')
    vi.mocked(membershipApi.getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 2,
        store_id: 1,
        name: '员工',
        status: 'active',
        role: 'employee',
        store: { id: 1, name: '服务端门店' },
      },
      application: null,
    })
    vi.mocked(membershipApi.getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: { id: 1, name: '服务端门店' },
    })
    const { useTokenStore } = await import('@/store')
    useTokenStore().setTokenInfo({ token: 'persisted-token' })
    const { navigateToInterceptor } = await import('./interceptor')

    expect(navigateToInterceptor.invoke({ url: '/pages/wardrobe/detail?id=9' })).toBe(false)
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/membership/index' })
    await vi.waitFor(() => {
      expect(uni.reLaunch).toHaveBeenLastCalledWith({ url: '/pages/wardrobe/detail?id=9' })
    })
  })

  it('恢复失败时清除旧门店并停留在成员状态页，不打开目标业务页', async () => {
    const membershipApi = await import('@/api/membership')
    vi.mocked(membershipApi.getEmployeeMembership).mockRejectedValue({ type: 'network', message: 'offline' })
    vi.mocked(membershipApi.getEmployeeProfile).mockResolvedValue({
      employee: { id: 3, name: '员工', nickname: null, mobile: null },
      store: null,
    })
    const { useBranchStore, useTokenStore } = await import('@/store')
    useTokenStore().setTokenInfo({ token: 'persisted-token' })
    useBranchStore().setCurrentBranch({ id: 'old-store', name: '旧门店' })
    const { navigateToInterceptor } = await import('./interceptor')

    expect(navigateToInterceptor.invoke({ url: '/pages/wardrobe/detail?id=9' })).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
    await vi.waitFor(() => expect(useTokenStore().getEmployeeContextStatus()).toBe('failed'))
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/membership/index' })
    expect(useBranchStore().currentBranch).toBeNull()
    expect(uni.reLaunch).not.toHaveBeenCalledWith({ url: '/pages/wardrobe/detail?id=9' })
  })

  it('访客直达店长管理页时转到登录', async () => {
    expect(await invoke('/pages/membership/manage')).toBe(false)
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/login/index' })
  })

  it('缺少 URL 时不触发跳转', async () => {
    expect(await invoke(undefined as unknown as string)).toBeUndefined()
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })

  it('全局安装导航拦截器且避免重复安装', async () => {
    const addInterceptor = vi.fn()
    Object.assign(uni, { addInterceptor })
    const { navigateToInterceptor, routeInterceptor } = await import('./interceptor')

    routeInterceptor.install()
    routeInterceptor.install()

    expect(addInterceptor).toHaveBeenCalledTimes(4)
    expect(addInterceptor).toHaveBeenCalledWith('navigateTo', navigateToInterceptor)
    expect(addInterceptor).toHaveBeenCalledWith('switchTab', navigateToInterceptor)
  })
})
