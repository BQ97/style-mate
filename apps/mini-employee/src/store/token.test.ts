import { createPinia } from 'pinia'
import { createPersistedState } from 'pinia-plugin-persistedstate'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { getRememberedRecognitionImage, rememberRecognitionImage } from '@/api/wardrobe'
import {
  logout as apiLogout,
  employeeWechatPhoneLogin,
  getWxCode,
} from '@/api/login'
import { getEmployeeMembership, getEmployeeProfile } from '@/api/membership'
import { useBranchStore } from './branch'
import { useTokenStore } from './token'
import { useUserStore } from './user'

vi.mock('@/api/login', () => ({
  employeeWechatPhoneLogin: vi.fn(),
  getWxCode: vi.fn(),
  logout: vi.fn(),
}))
vi.mock('@/api/membership', () => ({
  getEmployeeMembership: vi.fn(),
  getEmployeeProfile: vi.fn(),
}))

beforeEach(() => {
  vi.mocked(apiLogout).mockReset()
  vi.mocked(employeeWechatPhoneLogin).mockReset()
  vi.mocked(getWxCode).mockReset()
  vi.mocked(getEmployeeMembership).mockReset()
  vi.mocked(getEmployeeProfile).mockReset()
})

function prepareSession() {
  const tokenStore = useTokenStore()
  tokenStore.setTokenInfo({ token: 'secret-token' })
  useUserStore().setUserInfo({ userId: 7, username: '7', nickname: '员工' })
  useBranchStore().setCurrentBranch({ id: '10', name: '本店' })
  return tokenStore
}

describe('员工退出登录', () => {
  it('服务端撤销成功后清除身份和门店', async () => {
    const tokenStore = prepareSession()
    vi.mocked(apiLogout).mockResolvedValue({ revoked: true })

    await tokenStore.logout()

    expect(tokenStore.hasLogin).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
    expect(useUserStore().userInfo.userId).toBe(-1)
    expect(uni.removeStorageSync).toHaveBeenCalledWith('token')
  })

  it('会话失效时同步清除员工和门店作用域的私有识别图片引用', () => {
    const tokenStore = prepareSession()
    const scope = { employeeId: 7, branchId: '10' }
    rememberRecognitionImage(22, 'private/image-ref', scope)

    tokenStore.clearSession()

    expect(getRememberedRecognitionImage(22, scope)).toBeUndefined()
  })

  it('网络失败时保留会话，允许重试撤销', async () => {
    const tokenStore = prepareSession()
    vi.mocked(apiLogout).mockRejectedValue(new Error('network'))

    await expect(tokenStore.logout()).rejects.toThrow('network')

    expect(tokenStore.hasLogin).toBe(true)
    expect(useBranchStore().currentBranch?.id).toBe('10')
  })

  it('服务端确认令牌已失效时清除本地会话', async () => {
    const tokenStore = prepareSession()
    vi.mocked(apiLogout).mockRejectedValue({ statusCode: 401 })

    await tokenStore.logout()

    expect(tokenStore.hasLogin).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('业务响应确认令牌已失效时也清除本地会话', async () => {
    const tokenStore = prepareSession()
    vi.mocked(apiLogout).mockRejectedValue({ code: 401 })

    await tokenStore.logout()

    expect(tokenStore.hasLogin).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('服务端未确认撤销时保留会话，不伪造退出成功', async () => {
    const tokenStore = prepareSession()
    vi.mocked(apiLogout).mockResolvedValue({ revoked: false })

    await expect(tokenStore.logout()).rejects.toThrow('服务端未确认退出登录')

    expect(tokenStore.hasLogin).toBe(true)
    expect(useBranchStore().currentBranch?.id).toBe('10')
  })
})

describe('员工微信手机号登录与身份恢复', () => {
  it('应用重启从持久化恢复未设置有效期的单 token 时不误判过期', () => {
    const getStorageSync = vi.mocked(uni.getStorageSync)
    getStorageSync.mockImplementation((key: string) => key === 'token'
      ? JSON.stringify({ tokenInfo: { token: 'persisted-token' } })
      : null)
    try {
      const pinia = createPinia()
      pinia.use(createPersistedState({
        storage: { getItem: uni.getStorageSync, setItem: uni.setStorageSync },
      }))
      createApp({ render: () => null }).use(pinia)
      const tokenStore = useTokenStore()
      expect(tokenStore.updateNowTime().hasLogin).toBe(true)
      expect(tokenStore.updateNowTime().validToken).toBe('persisted-token')
    }
    finally {
      getStorageSync.mockReset()
      getStorageSync.mockReturnValue(null)
    }
  })

  it('应用重启后按有效令牌重新拉取并恢复服务端门店', async () => {
    const tokenStore = useTokenStore()
    tokenStore.setTokenInfo({ token: 'persisted-token' })
    vi.mocked(getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 31,
        store_id: 9,
        name: '店员',
        status: 'active',
        role: 'employee',
        store: { id: 9, name: '服务端门店' },
      },
      application: null,
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 21, name: '员工', nickname: '阿真', mobile: null },
      store: { id: 9, name: '服务端门店' },
    })

    await expect(tokenStore.restoreEmployeeContext()).resolves.toBe('verified')

    expect(useBranchStore().currentBranch).toEqual({ id: '9', name: '服务端门店', role: 'employee' })
    expect(tokenStore.getEmployeeContextStatus()).toBe('ready')
  })

  it('身份恢复网络失败时清除旧门店并允许停留在安全状态页重试', async () => {
    const tokenStore = prepareSession()
    vi.mocked(getEmployeeMembership).mockRejectedValue({ type: 'network', message: 'offline' })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 7, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await expect(tokenStore.restoreEmployeeContext()).resolves.toBe('unavailable')

    expect(tokenStore.hasLogin).toBe(true)
    expect(tokenStore.getEmployeeContextStatus()).toBe('failed')
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('服务端拒绝身份恢复时清除令牌与旧门店', async () => {
    const tokenStore = prepareSession()
    vi.mocked(getEmployeeMembership).mockRejectedValue({ code: 403, statusCode: 200 })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 7, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await expect(tokenStore.restoreEmployeeContext()).resolves.toBe('invalid')

    expect(tokenStore.hasLogin).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
    expect(useUserStore().userInfo.userId).toBe(-1)
  })

  it('登录后从服务端核验有效成员关系并设置门店上下文', async () => {
    const tokenStore = useTokenStore()
    vi.mocked(getWxCode).mockResolvedValue({ code: 'wx-code', errMsg: '', authResult: '' })
    vi.mocked(employeeWechatPhoneLogin).mockResolvedValue({
      access_token: 'fresh-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      employee: { id: 21, name: '真实姓名', role: 'store_manager' },
    })
    vi.mocked(getEmployeeMembership).mockResolvedValue({
      membership: {
        id: 31,
        store_id: 9,
        name: '店员',
        status: 'active',
        role: 'store_manager',
        store: { id: 9, name: '真实门店' },
      },
      application: null,
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 21, name: '真实姓名', nickname: '阿真', mobile: '13800000000' },
      store: { id: 9, name: '真实门店' },
    })

    await tokenStore.loginWithWechatPhone('phone-code')

    expect(employeeWechatPhoneLogin).toHaveBeenCalledTimes(1)
    expect(useBranchStore().currentBranch).toEqual({ id: '9', name: '真实门店', role: 'store_manager' })
    expect(useUserStore().userInfo).toMatchObject({ userId: 21, nickname: '阿真', role: 'store_manager' })
    expect(tokenStore.hasLogin).toBe(true)
  })

  it('登录期间重复触发复用同一请求，不会重复签发令牌', async () => {
    const tokenStore = useTokenStore()
    vi.mocked(getWxCode).mockResolvedValue({ code: 'wx-code', errMsg: '', authResult: '' })
    vi.mocked(employeeWechatPhoneLogin).mockResolvedValue({
      access_token: 'fresh-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      employee: { id: 21, name: '员工', role: 'employee' },
    })
    vi.mocked(getEmployeeMembership).mockResolvedValue({ membership: null, application: null })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 21, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await Promise.all([
      tokenStore.loginWithWechatPhone('phone-code'),
      tokenStore.loginWithWechatPhone('phone-code'),
    ])

    expect(employeeWechatPhoneLogin).toHaveBeenCalledTimes(1)
    expect(useBranchStore().currentBranch).toBeNull()
  })

  it('登录后无法核验成员信息时清除新令牌，不留下未验证会话', async () => {
    const tokenStore = useTokenStore()
    vi.mocked(getWxCode).mockResolvedValue({ code: 'wx-code', errMsg: '', authResult: '' })
    vi.mocked(employeeWechatPhoneLogin).mockResolvedValue({
      access_token: 'fresh-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      employee: { id: 21, name: '员工', role: 'employee' },
    })
    vi.mocked(getEmployeeMembership).mockRejectedValue(new Error('offline'))
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 21, name: '员工', nickname: null, mobile: null },
      store: null,
    })

    await expect(tokenStore.loginWithWechatPhone('phone-code')).rejects.toThrow('offline')

    expect(tokenStore.hasLogin).toBe(false)
    expect(useBranchStore().currentBranch).toBeNull()
  })
})
