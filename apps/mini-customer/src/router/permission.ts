import { getTabbarRedirectPath, tabbarStore } from '@/tabbar/store'
import { useTokenStore } from '@/store/token'
import { createCustomerLoginUrl, isCustomerPrivateRoute } from './customer-auth'

export const permission = {
  install(router) {
    router.beforeEach((to, from, next) => {
      const path = to.path
      const tokenStore = useTokenStore()
      if (isCustomerPrivateRoute(path) && !tokenStore.ensureValidSession()) {
        next(createCustomerLoginUrl(to.fullPath))
        return
      }

      // H5 直接输入地址栏、浏览器前进后退也要拦住角色不足的 tabbar 页面
      const redirectPath = getTabbarRedirectPath(path)
      if (redirectPath) {
        next(redirectPath)
        return
      }
      tabbarStore.setAutoCurIdx(path)
      next()
    })
  },
}
