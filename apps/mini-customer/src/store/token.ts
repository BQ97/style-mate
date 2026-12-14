import type { WechatPhoneLoginParams } from '@/api/customer'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { loginWithWechatPhone, logoutCustomer } from '@/api/customer'
import { useUserStore } from './user'

function isValidAccessToken(value: unknown): value is string {
  return typeof value === 'string' && value.trim().length > 0 && value === value.trim()
}

function readAccessToken(value: unknown): unknown {
  if (!value || typeof value !== 'object' || Array.isArray(value)) {
    return undefined
  }
  return (value as Record<string, unknown>).access_token
}

export const useTokenStore = defineStore(
  'token',
  () => {
    const accessToken = ref('')
    const isLoggingOut = ref(false)
    let sessionRevision = 0

    const hasLogin = computed(() => !isLoggingOut.value && isValidAccessToken(accessToken.value))
    const validToken = computed(() => isValidAccessToken(accessToken.value) ? accessToken.value : '')

    const clearAuth = () => {
      sessionRevision += 1
      accessToken.value = ''
      isLoggingOut.value = false
      uni.removeStorageSync('accessTokenExpireTime')
      uni.removeStorageSync('refreshTokenExpireTime')
      useUserStore().clearUserInfo()
    }

    const setAccessToken = (token: unknown) => {
      sessionRevision += 1
      if (!isValidAccessToken(token)) {
        clearAuth()
        return false
      }

      const changed = accessToken.value !== token
      accessToken.value = token
      isLoggingOut.value = false
      if (changed) {
        useUserStore().clearUserInfo()
      }
      return true
    }

    const updateNowTime = () => useTokenStore()

    const ensureValidSession = () => {
      if (isLoggingOut.value) {
        useUserStore().clearUserInfo()
        return false
      }
      if (!isValidAccessToken(accessToken.value)) {
        clearAuth()
        return false
      }
      return true
    }

    const loginWithPhone = async (params: WechatPhoneLoginParams) => {
      const loginRevision = ++sessionRevision
      useUserStore().clearUserInfo()

      try {
        const response = await loginWithWechatPhone(params)
        const token = readAccessToken(response)
        if (!isValidAccessToken(token)) {
          throw new Error('登录响应缺少有效 access_token')
        }
        if (sessionRevision !== loginRevision) {
          throw new Error('登录状态已变更，请重试。')
        }

        accessToken.value = token
        isLoggingOut.value = false
        const userStore = useUserStore()
        userStore.clearUserInfo()
        const profile = await userStore.fetchUserInfo()

        if (
          !profile
          || sessionRevision !== loginRevision
          || !isValidAccessToken(accessToken.value)
          || accessToken.value !== token
        ) {
          throw new Error('登录状态已变更，请重试。')
        }
        return response
      }
      catch (error) {
        if (sessionRevision === loginRevision) {
          clearAuth()
        }
        throw error
      }
    }

    const logout = async () => {
      if (isLoggingOut.value) {
        return
      }
      if (!isValidAccessToken(accessToken.value)) {
        clearAuth()
        return
      }

      const logoutRevision = ++sessionRevision
      isLoggingOut.value = true
      useUserStore().clearUserInfo()

      let logoutError: unknown
      try {
        await logoutCustomer()
      }
      catch (error) {
        logoutError = error
      }
      finally {
        if (sessionRevision === logoutRevision) {
          clearAuth()
        }
      }

      if (logoutError) {
        throw logoutError
      }
    }

    return {
      accessToken,
      hasLogin,
      validToken,
      setAccessToken,
      updateNowTime,
      clearAuth,
      ensureValidSession,
      loginWithPhone,
      logout,
    }
  },
  { persist: true },
)
