import { getTabbarRedirectPath, tabbarStore } from '@/tabbar/store'
import { resolveAccessRedirect } from './access'

export const permission = {
  install(router) {
    router.beforeEach(async (to) => {
      const path = to.path
      const accessRedirect = await resolveAccessRedirect(path)
      if (accessRedirect) {
        return accessRedirect
      }
      // H5 直接输入地址栏、浏览器前进后退也要拦住角色不足的 tabbar 页面
      const redirectPath = getTabbarRedirectPath(path)
      if (redirectPath) {
        return redirectPath
      }
      tabbarStore.setAutoCurIdx(path)
      return true
    })
  },
}
