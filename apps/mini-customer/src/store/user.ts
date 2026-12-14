import type { CustomerProfile } from '@/api/customer'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { getCustomerProfile } from '@/api/customer'

export interface CustomerProfileState extends CustomerProfile {
  role?: string
  roles?: string[]
}

export const useUserStore = defineStore(
  'user',
  () => {
    let profileRevision = 0
    const userInfo = ref<CustomerProfileState | null>(null)

    const setUserInfo = (profile: CustomerProfileState) => {
      profileRevision += 1
      userInfo.value = { ...profile }
    }

    const clearUserInfo = () => {
      profileRevision += 1
      userInfo.value = null
      uni.removeStorageSync('user')
    }

    const getProfileRevision = () => profileRevision

    const setUserInfoIfCurrent = (profile: CustomerProfileState, expectedRevision: number) => {
      if (profileRevision !== expectedRevision) {
        return false
      }
      setUserInfo(profile)
      return true
    }

    const fetchUserInfo = async () => {
      const requestRevision = profileRevision
      const response = await getCustomerProfile()
      if (profileRevision !== requestRevision) {
        return null
      }
      setUserInfo(response.customer)
      return response.customer
    }

    return {
      userInfo,
      clearUserInfo,
      getProfileRevision,
      fetchUserInfo,
      setUserInfo,
      setUserInfoIfCurrent,
    }
  },
  { persist: true },
)
