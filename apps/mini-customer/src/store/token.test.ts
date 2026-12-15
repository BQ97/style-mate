import { getCustomerProfile, loginWithWechatPhone, logoutCustomer } from '@/api/customer'
import { describe, expect, it, vi } from 'vitest'
import { useTokenStore } from './token'
import { useUserStore } from './user'

interface Deferred<T> {
  promise: Promise<T>
  resolve: (value: T) => void
}

function deferred<T>(): Deferred<T> {
  let resolve: (value: T) => void = () => {}
  const promise = new Promise<T>((resolvePromise) => {
    resolve = resolvePromise
  })
  return { promise, resolve }
}

vi.mock('@/api/customer', () => ({
  getCustomerProfile: vi.fn(),
  loginWithWechatPhone: vi.fn(),
  logoutCustomer: vi.fn(),
}))

const profile = {
  id: 8,
  name: 'Taylor',
  nickname: 'T',
  mobile: '13800000000',
  gender: null,
}

describe('useTokenStore customer Sanctum session', () => {
  it('saves the single Sanctum token and loads the authenticated profile', async () => {
    vi.mocked(loginWithWechatPhone).mockResolvedValue({
      access_token: 'sanctum-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      customer: { id: profile.id, name: profile.name },
    })
    vi.mocked(getCustomerProfile).mockResolvedValue({ customer: profile })

    const store = useTokenStore()
    await store.loginWithPhone({ login_code: 'login-code', phone_code: 'phone-code' })

    expect(store.hasLogin).toBe(true)
    expect(store.validToken).toBe('sanctum-token')
    expect(useUserStore().userInfo).toEqual(profile)
  })

  it('clears the token and cached profile when profile loading fails after login', async () => {
    vi.mocked(loginWithWechatPhone).mockResolvedValue({
      access_token: 'sanctum-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      customer: { id: profile.id, name: profile.name },
    })
    vi.mocked(getCustomerProfile).mockRejectedValue(new Error('profile unavailable'))

    const store = useTokenStore()
    await expect(store.loginWithPhone({ login_code: 'login-code', phone_code: 'phone-code' }))
      .rejects
      .toThrow('profile unavailable')

    expect(store.hasLogin).toBe(false)
    expect(store.validToken).toBe('')
    expect(useUserStore().userInfo).toBeNull()
  })

  it('revokes the server session and clears local identity on logout', async () => {
    const store = useTokenStore()
    store.setAccessToken('sanctum-token')
    useUserStore().setUserInfo(profile)
    vi.mocked(logoutCustomer).mockResolvedValue({ revoked: true })

    await store.logout()

    expect(logoutCustomer).toHaveBeenCalledOnce()
    expect(store.hasLogin).toBe(false)
    expect(useUserStore().userInfo).toBeNull()
  })

  it('clears local identity even when server logout cannot be confirmed', async () => {
    const store = useTokenStore()
    store.setAccessToken('sanctum-token')
    useUserStore().setUserInfo(profile)
    vi.mocked(logoutCustomer).mockRejectedValue(new Error('network unavailable'))

    await expect(store.logout())
      .rejects
      .toThrow('network unavailable')

    expect(store.hasLogin).toBe(false)
    expect(useUserStore().userInfo).toBeNull()
  })

  it('rejects corrupted persisted token values and clears cached profile on restoration', () => {
    const store = useTokenStore()
    store.accessToken = ['not-a-token'] as unknown as string
    useUserStore().setUserInfo(profile)

    expect(store.hasLogin).toBe(false)
    expect(store.validToken).toBe('')
    expect(store.ensureValidSession()).toBe(false)
    expect(store.accessToken).toBe('')
    expect(useUserStore().userInfo).toBeNull()
  })

  it('does not restore a profile response that completes after logout starts', async () => {
    const store = useTokenStore()
    const userStore = useUserStore()
    const profileRequest = deferred<{ customer: typeof profile }>()
    const logoutRequest = deferred<{ revoked: boolean }>()
    store.setAccessToken('sanctum-token')
    userStore.setUserInfo(profile)
    vi.mocked(getCustomerProfile).mockReturnValue(profileRequest.promise)
    vi.mocked(logoutCustomer).mockReturnValue(logoutRequest.promise)

    const pendingProfile = userStore.fetchUserInfo()
    const pendingLogout = store.logout()
    expect(store.hasLogin).toBe(false)
    expect(userStore.userInfo).toBeNull()

    profileRequest.resolve({ customer: profile })
    await expect(pendingProfile).resolves.toBeNull()
    logoutRequest.resolve({ revoked: true })
    await pendingLogout

    expect(store.validToken).toBe('')
    expect(userStore.userInfo).toBeNull()
  })

  it('does not establish a login whose response arrives after local auth was cleared', async () => {
    const store = useTokenStore()
    const loginRequest = deferred<{
      access_token: string
      token_type: 'Bearer'
      mobile_update_required: boolean
      customer: { id: number, name: string | null }
    }>()
    vi.mocked(loginWithWechatPhone).mockReturnValue(loginRequest.promise)

    const pendingLogin = store.loginWithPhone({ login_code: 'login-code', phone_code: 'phone-code' })
    store.clearAuth()
    loginRequest.resolve({
      access_token: 'late-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      customer: { id: profile.id, name: profile.name },
    })

    await expect(pendingLogin).rejects.toThrow('登录状态已变更')
    expect(store.hasLogin).toBe(false)
    expect(useUserStore().userInfo).toBeNull()
  })

  it('does not let an older logout response clear a newer login session', async () => {
    const store = useTokenStore()
    const logoutRequest = deferred<{ revoked: boolean }>()
    store.setAccessToken('old-token')
    useUserStore().setUserInfo(profile)
    vi.mocked(logoutCustomer).mockReturnValue(logoutRequest.promise)
    vi.mocked(loginWithWechatPhone).mockResolvedValue({
      access_token: 'new-token',
      token_type: 'Bearer',
      mobile_update_required: false,
      customer: { id: profile.id, name: profile.name },
    })
    vi.mocked(getCustomerProfile).mockResolvedValue({ customer: profile })

    const pendingLogout = store.logout()
    await store.loginWithPhone({ login_code: 'new-login', phone_code: 'new-phone' })
    logoutRequest.resolve({ revoked: true })
    await pendingLogout

    expect(store.validToken).toBe('new-token')
    expect(useUserStore().userInfo).toEqual(profile)
  })
})
