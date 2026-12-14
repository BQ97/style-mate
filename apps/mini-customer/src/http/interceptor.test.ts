import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { CustomRequestOptions } from '@/http/types'
import { useTokenStore } from '@/store/token'
import { uploadFileInterceptor } from './interceptor'

const handleAuthenticationExpired = vi.hoisted(() => vi.fn())

vi.mock('@/utils/auth', () => ({
  handleAuthenticationExpired,
}))

describe('uploadFile response interceptor', () => {
  beforeEach(() => {
    handleAuthenticationExpired.mockReset()
  })

  it('passes uni.uploadFile JSON responses to shared auth-expiry handling', () => {
    const store = useTokenStore()
    store.setAccessToken('account-a-token')
    const response = {
      statusCode: 200,
      data: JSON.stringify({ ret: 401, data: null, msg: '上传身份失效' }),
    }
    const originalSuccess = vi.fn()
    const options = { url: 'https://upload.example.test/upload', success: originalSuccess } as unknown as CustomRequestOptions
    uploadFileInterceptor.invoke(options)
    store.setAccessToken('account-b-token')

    options.success?.(response as unknown as UniApp.RequestSuccessCallbackResult)
    expect(handleAuthenticationExpired).toHaveBeenCalledWith({
      statusCode: 200,
      responseData: response.data,
      requestToken: 'account-a-token',
    })
    expect(originalSuccess).toHaveBeenCalledWith(response)
  })

  it('does not bind an unauthenticated upload 401 to a later login session', () => {
    const store = useTokenStore()
    store.clearAuth()
    const response = { statusCode: 401, data: 'unauthorized' }
    const options = { url: 'https://upload.example.test/upload' } as unknown as CustomRequestOptions
    uploadFileInterceptor.invoke(options)
    store.setAccessToken('account-b-token')

    options.success?.(response as unknown as UniApp.RequestSuccessCallbackResult)
    expect(handleAuthenticationExpired).toHaveBeenCalledWith({
      statusCode: 401,
      responseData: response.data,
      requestToken: null,
    })
  })
})
