/**
 * by 菲鸽 on 2025-08-19
 * 路由拦截，通常也是登录拦截
 * 黑、白名单的配置，请看 config.ts 文件， EXCLUDE_LOGIN_PATH_LIST
 */
import { getTabbarRedirectPath, tabbarStore } from '@/tabbar/store'
import { useBranchStore, useTokenStore } from '@/store'
import { getAccessRedirect, needsEmployeeContext } from './access'
import { getLastPage, parseUrlToObj } from '@/utils/index'

export const FG_LOG_ENABLE = false
let routeInterceptorsInstalled = false
let recoveryInProgress = false
let redirectingToRecoveryGate = false
let pendingProtectedUrl = ''

function buildUrl(path: string, query: Record<string, string>) {
  const search = Object.entries(query)
    .filter(([, value]) => value !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
    .join('&')
  return search ? `${path}?${search}` : path
}

function restoreAndReplayProtectedRoute() {
  if (recoveryInProgress)
    return

  recoveryInProgress = true
  const tokenStore = useTokenStore()
  void tokenStore.restoreEmployeeContext().then((result) => {
    const targetUrl = pendingProtectedUrl
    pendingProtectedUrl = ''
    if (!targetUrl)
      return

    if (result === 'invalid') {
      uni.reLaunch({ url: '/pages/login/index' })
      return
    }
    if (result === 'unavailable') {
      return
    }

    const branch = useBranchStore().currentBranch
    const accessRedirect = getAccessRedirect(
      targetUrl,
      tokenStore.updateNowTime().hasLogin,
      !!branch,
      branch?.role,
    )
    if (accessRedirect === '/pages/membership/index')
      return
    uni.reLaunch({ url: accessRedirect || targetUrl })
  }).catch(() => {
    pendingProtectedUrl = ''
    useBranchStore().clearBranch()
    uni.reLaunch({ url: '/pages/membership/index' })
  }).finally(() => {
    recoveryInProgress = false
  })
}

export const navigateToInterceptor = {
  // 注意，这里的url是 '/' 开头的，如 '/pages/index/index'，跟 'pages.json' 里面的 path 不同
  // 增加对相对路径的处理，BY 网友 @ideal
  invoke({ url, query }: { url: string, query?: Record<string, string> }) {
    if (url === undefined) {
      return
    }
    let { path, query: _query } = parseUrlToObj(url)

    FG_LOG_ENABLE && console.log('\n\n路由拦截器:-------------------------------------')
    FG_LOG_ENABLE && console.log('路由拦截器 1: url->', url, ', query ->', query)
    const myQuery = { ..._query, ...query }
    // /pages/route-interceptor/index?name=feige&age=30
    FG_LOG_ENABLE && console.log('路由拦截器 2: path->', path, ', _query ->', _query)
    FG_LOG_ENABLE && console.log('路由拦截器 3: myQuery ->', myQuery)

    // 处理相对路径
    if (!path.startsWith('/')) {
      const currentPath = getLastPage()?.route || ''
      const normalizedCurrentPath = currentPath.startsWith('/') ? currentPath : `/${currentPath}`
      const baseDir = normalizedCurrentPath.substring(0, normalizedCurrentPath.lastIndexOf('/'))
      path = `${baseDir}/${path}`
    }

    // // 处理路由不存在的情况
    // if (path !== '/' && !getAllPages().some(page => page.path === path)) {
    //   console.warn('路由不存在:', path)
    //   return false // 明确表示阻止原路由继续执行
    // }

    // // 插件页面
    // if (url.startsWith('plugin://')) {
    //   FG_LOG_ENABLE && console.log('路由拦截器 4: plugin:// 路径 ==>', url)
    //   path = url
    // }

    // tabbar 项配置的 roles 只能隐藏入口，页面本身还是会生成到 pages.json（编译期产物，没法按角色裁剪）。
    // 这里做运行时兜底：直接输入路由、分享进入、或首页恰好是受限页时，都不允许越权进入。
    const targetUrl = buildUrl(path, myQuery)
    const tokenStore = useTokenStore()
    const contextRequired = needsEmployeeContext(path)
    const sessionPresent = tokenStore.hasLoginInfo
    if (!sessionPresent || !tokenStore.updateNowTime().hasLogin)
      useBranchStore().clearBranch()
    const contextReady = tokenStore.getEmployeeContextStatus() === 'ready'

    if (contextRequired && sessionPresent && (!contextReady || !tokenStore.updateNowTime().hasLogin)) {
      pendingProtectedUrl = targetUrl
      restoreAndReplayProtectedRoute()
      if (path !== '/pages/membership/index') {
        redirectingToRecoveryGate = true
        uni.reLaunch({ url: '/pages/membership/index' })
      }
      return false
    }

    if (path === '/pages/membership/index') {
      if (redirectingToRecoveryGate)
        redirectingToRecoveryGate = false
      else if (recoveryInProgress)
        pendingProtectedUrl = ''
    }
    else if (!contextRequired && path !== '/pages/membership/index') {
      pendingProtectedUrl = ''
    }

    const branch = useBranchStore().currentBranch
    const accessRedirect = getAccessRedirect(path, tokenStore.updateNowTime().hasLogin, !!branch, branch?.role)
    if (accessRedirect) {
      uni.reLaunch({ url: accessRedirect })
      return false
    }

    const redirectPath = getTabbarRedirectPath(path)
    if (redirectPath) {
      FG_LOG_ENABLE && console.log('路由拦截器: 角色不足，拦截 ->', path, '，回退到 ->', redirectPath)
      uni.reLaunch({ url: redirectPath })
      return false // 明确表示阻止原路由继续执行
    }

    // 处理直接进入路由非首页时，tabbarIndex 不正确的问题
    tabbarStore.setAutoCurIdx(path)
  },
}

export const routeInterceptor = {
  install() {
    if (routeInterceptorsInstalled)
      return
    routeInterceptorsInstalled = true
    uni.addInterceptor('navigateTo', navigateToInterceptor)
    uni.addInterceptor('reLaunch', navigateToInterceptor)
    uni.addInterceptor('redirectTo', navigateToInterceptor)
    uni.addInterceptor('switchTab', navigateToInterceptor)
  },
}
