import type {
  ILoginForm,
} from '@/api/login'
import type { EmployeeMembershipCurrent } from '@/api/types/membership'
import type { IAuthLoginRes } from '@/api/types/login'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue' // 修复：导入 computed
import { clearRecognitionImagesExcept } from '@/api/wardrobe'
import { clearEmployeeStoreCaches } from '@/utils/employee-store-cache'
import {
  employeeWechatPhoneLogin as _employeeWechatPhoneLogin,
  login as _login,
  logout as _logout,
  refreshToken as _refreshToken,
  wxLogin as _wxLogin,
  getWxCode,
} from '@/api/login'
import { getEmployeeMembership, getEmployeeProfile } from '@/api/membership'
import { isDoubleTokenRes, isSingleTokenRes } from '@/api/types/login'
import { isDoubleTokenMode } from '@/utils'
import { useBranchStore } from './branch'
import { useUserStore } from './user'

// 初始化状态
const tokenInfoState = isDoubleTokenMode
  ? {
      accessToken: '',
      accessExpiresIn: 0,
      refreshToken: '',
      refreshExpiresIn: 0,
    }
  : {
      token: '',
      expiresIn: 0,
    }

export const useTokenStore = defineStore(
  'token',
  () => {
    // 定义用户信息
    const tokenInfo = ref<IAuthLoginRes>({ ...tokenInfoState })
    let phoneLoginPromise: Promise<Awaited<ReturnType<typeof _employeeWechatPhoneLogin>>> | null = null
    let employeeContextStatus: 'unknown' | 'loading' | 'ready' | 'failed' = 'unknown'
    let employeeContextPromise: Promise<EmployeeMembershipCurrent> | null = null
    let employeeContextGeneration = 0
    let lastVerifiedBranch: ReturnType<typeof useBranchStore>['currentBranch'] = null

    // 添加一个时间戳 ref 作为响应式依赖
    const nowTime = ref(Date.now())
    /**
     * 更新响应式数据:now
     * 确保isTokenExpired/isRefreshTokenExpired重新计算,而不是用错误过期缓存值
     * 可useTokenStore内部适时调用;也可链式调用:tokenStore.updateNowTime().hasLogin
     * @returns 最新的tokenStore实例
     */
    const updateNowTime = () => {
      nowTime.value = Date.now()
      return useTokenStore()
    }

    // 设置用户信息
    const setTokenInfo = (val: IAuthLoginRes) => {
      updateNowTime()
      tokenInfo.value = val

      // 计算并存储过期时间
      const now = Date.now()
      if (isSingleTokenRes(val)) {
        if (val.expiresIn === undefined) {
          uni.removeStorageSync('accessTokenExpireTime')
        }
        else {
          const expireTime = now + val.expiresIn * 1000
          uni.setStorageSync('accessTokenExpireTime', expireTime)
        }
        uni.removeStorageSync('refreshTokenExpireTime')
      }
      else if (isDoubleTokenRes(val)) {
        // 双token模式
        const accessExpireTime = now + val.accessExpiresIn * 1000
        const refreshExpireTime = now + val.refreshExpiresIn * 1000
        uni.setStorageSync('accessTokenExpireTime', accessExpireTime)
        uni.setStorageSync('refreshTokenExpireTime', refreshExpireTime)
      }
    }

    const clearEmployeeContext = () => {
      employeeContextGeneration += 1
      employeeContextPromise = null
      employeeContextStatus = 'failed'
      const branch = useBranchStore().currentBranch ?? lastVerifiedBranch
      const employeeId = Number(useUserStore().userInfo.userId)
      if (branch)
        clearEmployeeStoreCaches({ employeeId, storeId: Number(branch.id) })
      lastVerifiedBranch = null
      clearRecognitionImagesExcept(null)
      useBranchStore().clearBranch()
    }

    const clearSession = () => {
      clearEmployeeContext()
      updateNowTime()
      uni.removeStorageSync('accessTokenExpireTime')
      uni.removeStorageSync('refreshTokenExpireTime')
      tokenInfo.value = { ...tokenInfoState }
      uni.removeStorageSync('token')
      useUserStore().clearUserInfo()
    }

    /**
     * 判断token是否过期
     */
    const isTokenExpired = computed(() => {
      if (!tokenInfo.value) {
        return true
      }

      if (isSingleTokenRes(tokenInfo.value) && tokenInfo.value.expiresIn === undefined) {
        return false
      }

      const now = nowTime.value
      const expireTime = uni.getStorageSync('accessTokenExpireTime')

      if (!expireTime)
        return true
      return now >= expireTime
    })

    /**
     * 判断refreshToken是否过期
     */
    const isRefreshTokenExpired = computed(() => {
      if (!isDoubleTokenMode)
        return true

      const now = nowTime.value
      const refreshExpireTime = uni.getStorageSync('refreshTokenExpireTime')

      if (!refreshExpireTime)
        return true
      return now >= refreshExpireTime
    })

    /**
     * 登录成功后处理逻辑
     * @param tokenInfo 登录返回的token信息
     */
    async function _postLogin(tokenInfo: IAuthLoginRes) {
      setTokenInfo(tokenInfo)
      const userStore = useUserStore()
      await userStore.fetchUserInfo()
    }

    const refreshEmployeeContext = () => {
      if (employeeContextPromise)
        return employeeContextPromise

      const generation = employeeContextGeneration
      employeeContextStatus = 'loading'
      const previousBranch = useBranchStore().currentBranch
      useBranchStore().clearBranch()
      const request = Promise.resolve().then(async () => {
        try {
          const [membershipData, profileData] = await Promise.all([
            getEmployeeMembership(),
            getEmployeeProfile(),
          ])
          if (generation !== employeeContextGeneration)
            throw new Error('员工身份已变化，取消旧门店恢复')

          const membership = membershipData.membership
          if (!Number.isSafeInteger(profileData.employee?.id) || profileData.employee.id <= 0) {
            throw new Error('员工资料响应格式无效')
          }
          if (membership && (
            !membership.store
            || !Number.isSafeInteger(membership.store.id)
            || membership.store.id !== membership.store_id
            || !membership.store.name
          )) {
            throw new Error('门店成员关系响应格式无效')
          }
          const role = membership?.role ?? 'employee'
          if (previousBranch && previousBranch.id !== String(membership?.store.id ?? '')) {
            clearEmployeeStoreCaches({
              employeeId: Number(useUserStore().userInfo.userId),
              storeId: Number(previousBranch.id),
            })
          }
          lastVerifiedBranch = membership
            ? { id: String(membership.store.id), name: membership.store.name, role: membership.role }
            : null
          const userStore = useUserStore()
          userStore.setUserInfo({
            ...userStore.userInfo,
            userId: profileData.employee.id,
            username: String(profileData.employee.id),
            nickname: profileData.employee.nickname || profileData.employee.name || '员工',
            role,
          })

          if (membership) {
            useBranchStore().setCurrentBranch({
              id: String(membership.store.id),
              name: membership.store.name,
              role: membership.role,
            })
          }
          employeeContextStatus = 'ready'
          return membershipData
        }
        catch (error) {
          if (generation === employeeContextGeneration) {
            employeeContextStatus = 'failed'
            useBranchStore().clearBranch()
          }
          throw error
        }
        finally {
          if (employeeContextPromise === request)
            employeeContextPromise = null
        }
      })
      employeeContextPromise = request
      return request
    }

    const getEmployeeContextStatus = () => employeeContextStatus

    /**
     * 用户登录
     * 有的时候后端会用一个接口返回token和用户信息，有的时候会分开2个接口，一个获取token，一个获取用户信息
     * （各有利弊，看业务场景和系统复杂度），这里使用2个接口返回的来模拟
     * @param loginForm 登录参数
     * @returns 登录结果
     */
    const login = async (loginForm: ILoginForm) => {
      try {
        const res = await _login(loginForm)
        console.log('普通登录-res: ', res)
        await _postLogin(res)
        uni.showToast({
          title: '登录成功',
          icon: 'success',
        })
        return res
      }
      catch (error) {
        console.error('登录失败:', error)
        uni.showToast({
          title: '登录失败，请重试',
          icon: 'error',
        })
        throw error
      }
      finally {
        updateNowTime()
      }
    }

    /**
     * 微信登录
     * 有的时候后端会用一个接口返回token和用户信息，有的时候会分开2个接口，一个获取token，一个获取用户信息
     * （各有利弊，看业务场景和系统复杂度），这里使用2个接口返回的来模拟
     * @returns 登录结果
     */
    const wxLogin = async () => {
      try {
        // 获取微信小程序登录的code
        const code = await getWxCode()
        console.log('微信登录-code: ', code)
        const res = await _wxLogin(code)
        console.log('微信登录-res: ', res)
        await _postLogin(res)
        uni.showToast({
          title: '登录成功',
          icon: 'success',
        })
        return res
      }
      catch (error) {
        console.error('微信登录失败:', error)
        uni.showToast({
          title: '微信登录失败，请重试',
          icon: 'error',
        })
        throw error
      }
      finally {
        updateNowTime()
      }
    }

    const loginWithWechatPhone = (phoneCode: string) => {
      if (phoneLoginPromise)
        return phoneLoginPromise

      clearEmployeeContext()
      employeeContextPromise = null
      employeeContextStatus = 'unknown'
      phoneLoginPromise = (async () => {
        try {
          const loginResult = await getWxCode()
          if (!loginResult.code)
            throw new Error('获取微信登录凭证失败')

          const res = await _employeeWechatPhoneLogin({
            login_code: loginResult.code,
            phone_code: phoneCode,
          })
          setTokenInfo({ token: res.access_token })
          try {
            await refreshEmployeeContext()
          }
          catch (error) {
            clearSession()
            throw error
          }
          uni.showToast({ title: '登录成功', icon: 'success' })
          return res
        }
        finally {
          updateNowTime()
          phoneLoginPromise = null
        }
      })()
      return phoneLoginPromise
    }

    /**
     * 退出登录 并 删除用户信息
     */
    const logout = async () => {
      try {
        const result = await _logout()
        if (!result.revoked)
          throw new Error('服务端未确认退出登录')
      }
      catch (error) {
        const statusCode = typeof error === 'object' && error !== null && 'statusCode' in error
          ? error.statusCode
          : undefined
        const code = typeof error === 'object' && error !== null && 'code' in error
          ? error.code
          : undefined
        if (statusCode !== 401 && code !== 401)
          throw error
      }
      clearSession()
    }

    /**
     * 刷新token
     * @returns 刷新结果
     */
    const refreshToken = async () => {
      if (!isDoubleTokenMode) {
        console.error('单token模式不支持刷新token')
        throw new Error('单token模式不支持刷新token')
      }

      try {
        // 安全检查，确保refreshToken存在
        if (!isDoubleTokenRes(tokenInfo.value) || !tokenInfo.value.refreshToken) {
          throw new Error('无效的refreshToken')
        }

        const refreshToken = tokenInfo.value.refreshToken
        const res = await _refreshToken(refreshToken)
        console.log('刷新token-res: ', res)
        setTokenInfo(res)
        return res
      }
      catch (error) {
        console.error('刷新token失败:', error)
        throw error
      }
      finally {
        updateNowTime()
      }
    }

    /**
     * 获取有效的token
     * 注意：在computed中不直接调用异步函数，只做状态判断
     * 实际的刷新操作应由调用方处理
     * 建议这样使用 tokenStore.updateNowTime().validToken
     */
    const getValidToken = computed(() => {
      // token已过期，返回空
      if (isTokenExpired.value) {
        return ''
      }

      if (isSingleTokenRes(tokenInfo.value))
        return tokenInfo.value.token
      return isDoubleTokenRes(tokenInfo.value) ? tokenInfo.value.accessToken : ''
    })

    /**
     * 检查是否有登录信息（不考虑token是否过期）
     */
    const hasLoginInfo = computed(() => {
      if (!tokenInfo.value) {
        return false
      }
      if (isSingleTokenRes(tokenInfo.value))
        return !!tokenInfo.value.token
      return isDoubleTokenRes(tokenInfo.value) && !!tokenInfo.value.accessToken
    })

    /**
     * 检查是否已登录且token有效
     * 建议这样使用tokenStore.updateNowTime().hasLogin
     */
    const hasValidLogin = computed(() => {
      console.log('hasValidLogin', hasLoginInfo.value, !isTokenExpired.value)
      return hasLoginInfo.value && !isTokenExpired.value
    })

    /**
     * 尝试获取有效的token，如果过期且可刷新，则刷新token
     * @returns 有效的token或空字符串
     */
    const tryGetValidToken = async (): Promise<string> => {
      updateNowTime()
      if (!getValidToken.value && isDoubleTokenMode && !isRefreshTokenExpired.value) {
        try {
          await refreshToken()
          return getValidToken.value
        }
        catch (error) {
          console.error('尝试刷新token失败:', error)
          return ''
        }
      }
      return getValidToken.value
    }

    const restoreEmployeeContext = async (): Promise<'verified' | 'guest' | 'invalid' | 'unavailable'> => {
      updateNowTime()
      if (employeeContextStatus === 'ready' && hasValidLogin.value)
        return 'verified'

      lastVerifiedBranch = useBranchStore().currentBranch ?? lastVerifiedBranch
      useBranchStore().clearBranch()
      if (!hasLoginInfo.value)
        return 'guest'

      const validToken = await tryGetValidToken()
      if (!validToken) {
        clearSession()
        return 'invalid'
      }

      try {
        await refreshEmployeeContext()
        return 'verified'
      }
      catch (error) {
        const code = typeof error === 'object' && error !== null && 'code' in error && typeof error.code === 'number'
          ? error.code
          : typeof error === 'object' && error !== null && 'statusCode' in error && typeof error.statusCode === 'number'
            ? error.statusCode
            : undefined
        if (code === 401 || code === 403) {
          clearSession()
          return 'invalid'
        }
        return 'unavailable'
      }
    }

    return {
      // 核心API方法
      login,
      wxLogin,
      loginWithWechatPhone,
      refreshEmployeeContext,
      restoreEmployeeContext,
      getEmployeeContextStatus,
      logout,
      clearSession,
      clearEmployeeContext,

      // 认证状态判断（最常用的）
      hasLogin: hasValidLogin,
      hasLoginInfo,

      // 内部系统使用的方法
      refreshToken,
      tryGetValidToken,
      validToken: getValidToken,

      // 调试或特殊场景可能需要直接访问的信息
      tokenInfo,
      setTokenInfo,
      updateNowTime,
    }
  },
  {
    // 添加持久化配置，确保刷新页面后token信息不丢失
    persist: true,
  },
)
