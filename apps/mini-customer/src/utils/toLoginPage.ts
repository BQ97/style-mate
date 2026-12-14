import { getLastPage } from '@/utils'
import { debounce } from '@/utils/debounce'
import { createCustomerLoginUrl, CUSTOMER_LOGIN_ROUTE, sanitizeCustomerRedirect } from '@/router/customer-auth'

interface ToLoginPageOptions {
  /**
   * 跳转模式, uni.navigateTo | uni.reLaunch
   * @default 'navigateTo'
   */
  mode?: 'navigateTo' | 'reLaunch'
  redirect?: string
}

/**
 * 跳转到登录页, 带防抖处理
 *
 * 如果要立即跳转，不做延时，可以使用 `toLoginPage.flush()` 方法
 */
export const toLoginPage = debounce((options: ToLoginPageOptions = {}) => {
  const { mode = 'navigateTo', redirect } = options
  const currentPage = getLastPage()
  const currentUrl = currentPage?.$page?.fullPath || (currentPage?.route ? `/${currentPage.route}` : '')
  const target = sanitizeCustomerRedirect(redirect || currentUrl)
  const url = createCustomerLoginUrl(target)

  if (currentUrl.split('?')[0] === CUSTOMER_LOGIN_ROUTE) {
    return
  }

  if (mode === 'navigateTo') {
    uni.navigateTo({ url })
  }
  else {
    uni.reLaunch({ url })
  }
}, 500)
