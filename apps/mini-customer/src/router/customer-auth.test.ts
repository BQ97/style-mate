import { describe, expect, it } from 'vitest'
import {
  createCustomerLoginUrl,
  getCustomerRedirectTarget,
  isCustomerPrivateRoute,
  sanitizeCustomerRedirect,
} from './customer-auth'

describe('customer route authentication', () => {
  it('marks customer data routes private while leaving public claim previews accessible', () => {
    expect(isCustomerPrivateRoute('/pages/me/me')).toBe(true)
    expect(isCustomerPrivateRoute('/pages/wardrobe/add')).toBe(true)
    expect(isCustomerPrivateRoute('/pages/outfit/editor')).toBe(true)
    expect(isCustomerPrivateRoute('/pages/service/index')).toBe(true)
    expect(isCustomerPrivateRoute('/pages/service/claim')).toBe(false)
    expect(isCustomerPrivateRoute('/pages/index/index')).toBe(false)
  })

  it('keeps the original private route query when redirecting to login', () => {
    expect(getCustomerRedirectTarget('/pages/wardrobe/add?category=outerwear', { from: 'share' }))
      .toBe('/pages/wardrobe/add?category=outerwear&from=share')
    expect(createCustomerLoginUrl('/pages/outfit/editor?id=17'))
      .toBe('/pages/login/index?redirect=%2Fpages%2Foutfit%2Feditor%3Fid%3D17')
  })

  it('rejects external, login, and public redirect targets', () => {
    expect(sanitizeCustomerRedirect('https://example.com')).toBe('')
    expect(sanitizeCustomerRedirect('/pages/login/index')).toBe('')
    expect(sanitizeCustomerRedirect('/pages/index/index')).toBe('')
  })
})
