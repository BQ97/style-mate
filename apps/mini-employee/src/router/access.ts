import { normalizeRoutePath } from '@/tabbar/store'
import { useBranchStore, useTokenStore } from '@/store'

const LOGIN_PATH = '/pages/login/index'
const MEMBERSHIP_PATH = '/pages/membership/index'
const PRIVATE_PATHS = new Set(['/pages/membership/manage'])
const GUEST_VIEWABLE_PATHS = new Set([
  '/pages/index/index',
  '/pages/wardrobe/index',
  '/pages/me/me',
])
const BUSINESS_PATH_PREFIXES = [
  '/pages/index/index',
  '/pages/wardrobe/',
  '/pages/outfit/',
  '/pages/try-on/',
  '/pages/subscription/',
]

export function isEmployeeBusinessPath(path: string): boolean {
  const normalized = normalizeRoutePath(path)
  const target = normalized === '/' ? '/pages/index/index' : normalized
  return BUSINESS_PATH_PREFIXES.some(prefix => target === prefix || target.startsWith(prefix))
}

export function needsEmployeeContext(path: string): boolean {
  const target = normalizeRoutePath(path)
  return PRIVATE_PATHS.has(target) || isEmployeeBusinessPath(target)
}

export function getAccessRedirect(path: string, hasLogin: boolean, hasStore: boolean, role?: string): string {
  const target = normalizeRoutePath(path) === '/' ? '/pages/index/index' : normalizeRoutePath(path)
  if (PRIVATE_PATHS.has(target)) {
    if (!hasLogin)
      return LOGIN_PATH
    if (!hasStore)
      return MEMBERSHIP_PATH
    if (role !== 'store_manager')
      return '/pages/me/me'
    return ''
  }
  if (isEmployeeBusinessPath(target)) {
    if (!hasLogin && !GUEST_VIEWABLE_PATHS.has(target))
      return LOGIN_PATH
    if (hasLogin && !hasStore)
      return MEMBERSHIP_PATH
  }
  return ''
}

export async function resolveAccessRedirect(path: string): Promise<string> {
  const tokenStore = useTokenStore()
  if (!tokenStore.hasLoginInfo || !tokenStore.updateNowTime().hasLogin)
    useBranchStore().clearBranch()
  if (needsEmployeeContext(path) && tokenStore.hasLoginInfo) {
    try {
      const result = await tokenStore.restoreEmployeeContext()
      if (result === 'invalid')
        return LOGIN_PATH
      if (result === 'unavailable')
        return MEMBERSHIP_PATH
    }
    catch {
      return MEMBERSHIP_PATH
    }
  }
  const branch = useBranchStore().currentBranch
  return getAccessRedirect(path, tokenStore.updateNowTime().hasLogin, !!branch, branch?.role)
}

export function requireBusinessAccess(): boolean {
  const tokenStore = useTokenStore()
  if (!tokenStore.updateNowTime().hasLogin) {
    useBranchStore().clearBranch()
    uni.navigateTo({ url: LOGIN_PATH })
    return false
  }
  if (tokenStore.getEmployeeContextStatus() !== 'ready' || !useBranchStore().currentBranch) {
    useBranchStore().clearBranch()
    uni.navigateTo({ url: MEMBERSHIP_PATH })
    return false
  }
  return true
}
