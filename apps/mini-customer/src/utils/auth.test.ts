import { beforeEach, describe, expect, it, vi } from 'vitest'
import { handleUploadResponse } from '@/http/interceptor'
import { handleAuthenticationExpired } from './auth'

const mocks = vi.hoisted(() => ({
  clearAuth: vi.fn(),
  currentToken: 'session-token',
  toLoginPage: Object.assign(vi.fn(), { flush: vi.fn() }),
}))

vi.mock('@/store/token', () => ({
  useTokenStore: () => ({
    validToken: mocks.currentToken,
    clearAuth: mocks.clearAuth,
  }),
}))

vi.mock('@/utils/toLoginPage', () => ({
  toLoginPage: mocks.toLoginPage,
}))

describe('shared authentication-expiry handler', () => {
  beforeEach(() => {
    mocks.currentToken = 'session-token'
    mocks.clearAuth.mockReset()
    mocks.toLoginPage.mockReset()
    mocks.toLoginPage.flush.mockReset()
  })

  it('clears local identity and guides the user to login for ret=401', () => {
    const responseData = { ret: 401, data: null, msg: '会话已失效' }

    expect(handleAuthenticationExpired({ statusCode: 200, responseData, requestToken: 'session-token' })).toBe(true)
    expect(mocks.clearAuth).toHaveBeenCalledOnce()
    expect(uni.showToast).toHaveBeenCalledWith({ title: '会话已失效', icon: 'none' })
    expect(mocks.toLoginPage).toHaveBeenCalledWith({ mode: 'reLaunch', redirect: undefined })
    expect(mocks.toLoginPage.flush).toHaveBeenCalledOnce()
  })

  it('clears local identity for an HTTP 401 even when the response is not JSON', () => {
    expect(handleAuthenticationExpired({
      statusCode: 401,
      responseData: 'unauthorized',
      requestToken: 'session-token',
    })).toBe(true)
    expect(mocks.clearAuth).toHaveBeenCalledOnce()
    expect(mocks.toLoginPage).toHaveBeenCalledOnce()
    expect(mocks.toLoginPage.flush).toHaveBeenCalledOnce()
  })

  it('does not clear identity for ownership errors', () => {
    expect(handleAuthenticationExpired({
      statusCode: 200,
      responseData: { ret: 403, msg: '无权访问' },
      requestToken: 'session-token',
    })).toBe(false)
    expect(mocks.clearAuth).not.toHaveBeenCalled()
    expect(mocks.toLoginPage).not.toHaveBeenCalled()
  })

  it('detects ret=401 in uni.uploadFile JSON text responses', () => {
    const response = {
      statusCode: 200,
      data: JSON.stringify({ ret: 401, data: null, msg: '上传身份失效' }),
    }

    expect(handleUploadResponse(response, 'session-token')).toBe(response)
    expect(mocks.clearAuth).toHaveBeenCalledOnce()
    expect(mocks.toLoginPage).toHaveBeenCalledWith({ mode: 'reLaunch', redirect: undefined })
    expect(mocks.toLoginPage.flush).toHaveBeenCalledOnce()
  })

  it('ignores a late 401 belonging to account A after account B is active', () => {
    mocks.currentToken = 'account-b-token'

    expect(handleAuthenticationExpired({
      statusCode: 401,
      requestToken: 'account-a-token',
    })).toBe(false)
    expect(mocks.clearAuth).not.toHaveBeenCalled()
    expect(mocks.toLoginPage).not.toHaveBeenCalled()
  })

  it('does not clear a newly established session for an unauthenticated request 401', () => {
    mocks.currentToken = 'account-b-token'

    expect(handleAuthenticationExpired({
      statusCode: 401,
      requestToken: null,
    })).toBe(false)
    expect(mocks.clearAuth).not.toHaveBeenCalled()
    expect(mocks.toLoginPage).not.toHaveBeenCalled()
  })
})
