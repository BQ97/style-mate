import type { IResponse } from './types'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useTokenStore } from '@/store/token'
import { httpGet } from './http'

const mocks = vi.hoisted(() => ({
  handleAuthenticationExpired: vi.fn(),
}))

vi.mock('@/utils/auth', () => ({
  handleAuthenticationExpired: mocks.handleAuthenticationExpired,
}))

function respond(data: Partial<IResponse>, statusCode = 200) {
  vi.mocked(uni.request).mockImplementation(((options: UniApp.RequestOptions) => {
    options.success?.({
      data,
      statusCode,
      header: {},
    } as UniApp.RequestSuccessCallbackResult)
    return {} as UniApp.RequestTask
  }) as unknown as typeof uni.request)
}

describe('customer API HTTP response handling', () => {
  beforeEach(() => {
    vi.mocked(uni.request).mockReset()
    mocks.handleAuthenticationExpired.mockReset()
  })

  it('unwraps successful ret/data/msg responses', async () => {
    respond({ ret: 200, data: { id: 8 }, msg: 'ok' })

    await expect(httpGet<{ id: number }>('/api/customer/system/profile'))
      .resolves
      .toEqual({ id: 8 })
  })

  it('classifies HTTP 200 ownership and validation errors without dropping context', async () => {
    respond({ ret: 403, data: null, msg: '无权访问该记录' })
    await expect(httpGet('/api/customer/outfits/17'))
      .rejects
      .toMatchObject({ type: 'forbidden', code: 403, message: '无权访问该记录' })

    respond({ ret: 422, data: null, msg: '姓名格式不正确' })
    await expect(httpGet('/api/customer/system/profile'))
      .rejects
      .toMatchObject({ type: 'validation', code: 422, message: '姓名格式不正确' })
  })

  it('clears expired Sanctum identity and guides the user to login for HTTP 200 ret=401', async () => {
    respond({ ret: 401, data: null, msg: '登录已失效' })

    await expect(httpGet('/api/customer/system/profile'))
      .rejects
      .toMatchObject({ type: 'auth', code: 401, message: '登录已失效' })

    expect(mocks.handleAuthenticationExpired).toHaveBeenCalledWith({
      statusCode: 200,
      responseData: { ret: 401, data: null, msg: '登录已失效' },
      requestToken: null,
      message: '登录已失效',
      showToast: true,
    })
  })

  it('binds a 401 to the token active when the request was sent', async () => {
    const tokenStore = useTokenStore()
    tokenStore.setAccessToken('account-a-token')
    let respond: (result: UniApp.RequestSuccessCallbackResult) => void = () => {}
    vi.mocked(uni.request).mockImplementation(((options: UniApp.RequestOptions) => {
      respond = result => options.success?.(result)
      return {} as UniApp.RequestTask
    }) as unknown as typeof uni.request)

    const request = httpGet('/api/customer/system/profile')
    tokenStore.setAccessToken('account-b-token')
    respond({ data: { ret: 401 }, statusCode: 401, header: {} } as unknown as UniApp.RequestSuccessCallbackResult)

    await expect(request).rejects.toMatchObject({ type: 'auth', code: 401 })
    expect(mocks.handleAuthenticationExpired).toHaveBeenCalledWith(expect.objectContaining({
      requestToken: 'account-a-token',
    }))
  })

  it('keeps tokenless 401 responses bound to the unauthenticated request', async () => {
    const tokenStore = useTokenStore()
    tokenStore.clearAuth()
    let respond: (result: UniApp.RequestSuccessCallbackResult) => void = () => {}
    vi.mocked(uni.request).mockImplementation(((options: UniApp.RequestOptions) => {
      respond = result => options.success?.(result)
      return {} as UniApp.RequestTask
    }) as unknown as typeof uni.request)

    const request = httpGet('/api/customer/auth/wechat/phone-login')
    tokenStore.setAccessToken('account-b-token')
    respond({ data: { ret: 401 }, statusCode: 401, header: {} } as unknown as UniApp.RequestSuccessCallbackResult)

    await expect(request).rejects.toMatchObject({ type: 'auth', code: 401 })
    expect(mocks.handleAuthenticationExpired).toHaveBeenCalledWith(expect.objectContaining({
      requestToken: null,
    }))
  })

  it('continues to accept the legacy code envelope for existing callers', async () => {
    respond({ code: 0, data: 'legacy response' })

    await expect(httpGet<string>('/legacy'))
      .resolves
      .toBe('legacy response')
  })
})
