import { useTokenStore } from '@/store/token'
import { toLoginPage } from '@/utils/toLoginPage'

export interface AuthenticationExpiredOptions {
  statusCode?: number
  responseData?: unknown
  requestToken?: string | null
  redirect?: string
  message?: string
  showToast?: boolean
}

function parseResponseData(responseData: unknown): Record<string, unknown> | undefined {
  if (typeof responseData === 'string') {
    try {
      return parseResponseData(JSON.parse(responseData) as unknown)
    }
    catch {
      return undefined
    }
  }
  if (responseData && typeof responseData === 'object' && !Array.isArray(responseData)) {
    return responseData as Record<string, unknown>
  }
  return undefined
}

function isAuthenticationExpired(statusCode?: number, responseData?: unknown) {
  if (statusCode === 401) {
    return true
  }
  const body = parseResponseData(responseData)
  return body?.ret === 401 || body?.code === 401
}

/**
 * Shared handler for HTTP 401 and business ret/code=401 responses, including
 * the JSON string returned by uni.uploadFile.
 */
export function handleAuthenticationExpired(options: AuthenticationExpiredOptions) {
  if (!isAuthenticationExpired(options.statusCode, options.responseData)) {
    return false
  }

  const tokenStore = useTokenStore()
  if (!options.requestToken || tokenStore.validToken !== options.requestToken) {
    return false
  }

  const body = parseResponseData(options.responseData)
  const bodyMessage = typeof body?.msg === 'string'
    ? body.msg
    : typeof body?.message === 'string'
      ? body.message
      : undefined
  const message = options.message || bodyMessage || '登录已失效，请重新登录'

  tokenStore.clearAuth()
  if (options.showToast !== false) {
    uni.showToast({ title: message, icon: 'none' })
  }
  toLoginPage({ mode: 'reLaunch', redirect: options.redirect })
  toLoginPage.flush()
  return true
}
