import { stringifyQuery } from '@/http/tools/queryString'

export const CUSTOMER_LOGIN_ROUTE = '/pages/login/index'

export function normalizeCustomerPath(path: string) {
  const route = path.split('?')[0].split('#')[0]
  return route.startsWith('/') ? route : `/${route}`
}

export function isCustomerPrivateRoute(path: string) {
  const route = normalizeCustomerPath(path)
  return route === '/pages/me/me'
    || route === '/pages/service/index'
    || route.startsWith('/pages/wardrobe/')
    || route.startsWith('/pages/outfit/')
    || route.startsWith('/pages/try-on/')
    || route.startsWith('/pages/tryon/')
}

function decodeQueryPart(value: string) {
  try {
    return decodeURIComponent(value.replace(/\+/g, ' '))
  }
  catch {
    return value
  }
}

function parseQuery(queryString: string) {
  const query: Record<string, string | string[]> = {}
  for (const part of queryString.split('&').filter(Boolean)) {
    const separator = part.indexOf('=')
    const key = decodeQueryPart(separator < 0 ? part : part.slice(0, separator))
    const value = decodeQueryPart(separator < 0 ? '' : part.slice(separator + 1))
    const existing = query[key]
    query[key] = existing === undefined
      ? value
      : Array.isArray(existing)
        ? [...existing, value]
        : [existing, value]
  }
  return query
}

export function getCustomerRedirectTarget(url: string, query?: Record<string, string>) {
  if (!url || url.startsWith('//') || url.includes('://')) {
    return ''
  }

  const [rawPath, ...queryParts] = url.split('?')
  const path = normalizeCustomerPath(rawPath)
  if (!isCustomerPrivateRoute(path)) {
    return ''
  }

  const values = { ...parseQuery(queryParts.join('?')), ...query }
  const queryString = stringifyQuery(values)
  return queryString ? `${path}?${queryString}` : path
}

export function sanitizeCustomerRedirect(target?: string) {
  return target ? getCustomerRedirectTarget(target) : ''
}

export function createCustomerLoginUrl(redirectTarget?: string) {
  const safeTarget = sanitizeCustomerRedirect(redirectTarget)
  return safeTarget
    ? `${CUSTOMER_LOGIN_ROUTE}?redirect=${encodeURIComponent(safeTarget)}`
    : CUSTOMER_LOGIN_ROUTE
}
