<script setup lang="ts">
import packageInfo from '../../../package.json'
import { onLoad } from '@dcloudio/uni-app'
import { useTokenStore } from '@/store/token'
import { tabbarList } from '@/tabbar/config'
import { normalizeCustomerPath, sanitizeCustomerRedirect } from '@/router/customer-auth'

definePage({
  style: {
    navigationBarTitleText: '微信手机号登录',
    navigationBarBackgroundColor: '#f1f1f1',
  },
})

interface PhoneNumberEvent {
  detail: {
    code?: string
    errMsg?: string
  }
}

const tokenStore = useTokenStore()
const isSubmitting = ref(false)
const errorMessage = ref('')
const returnTarget = ref('')
const version = packageInfo.version

onLoad((query) => {
  returnTarget.value = typeof query?.redirect === 'string'
    ? sanitizeCustomerRedirect(query.redirect)
    : ''
})

function requestWechatLoginCode() {
  return new Promise<string>((resolve, reject) => {
    uni.login({
      provider: 'weixin',
      success: (result) => {
        if (result.code) {
          resolve(result.code)
        }
        else {
          reject(new Error('未获取到微信登录凭证，请重试。'))
        }
      },
      fail: () => reject(new Error('微信登录暂不可用，请稍后重试。')),
    })
  })
}

function getErrorMessage(error: unknown) {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string') {
    return error.message
  }
  return '登录失败，请稍后重试。'
}

function navigateAfterLogin() {
  const target = returnTarget.value
  if (!target) {
    uni.switchTab({ url: '/pages/index/index' })
    return
  }

  const path = normalizeCustomerPath(target)
  const tab = tabbarList.find(item => normalizeCustomerPath(item.pagePath) === path)
  if (tab && !target.includes('?')) {
    uni.switchTab({ url: tab.pagePath })
    return
  }
  uni.reLaunch({ url: target })
}

function continueAsGuest() {
  if (isSubmitting.value) {
    return
  }
  uni.switchTab({
    url: '/pages/index/index',
    fail: () => uni.showToast({ title: '返回首页失败，请重试', icon: 'none' }),
  })
}

async function handlePhoneNumber(event: PhoneNumberEvent) {
  if (isSubmitting.value) {
    return
  }

  const phoneCode = event.detail?.code
  if (!phoneCode) {
    errorMessage.value = event.detail?.errMsg?.includes('deny')
      ? '需要授权微信手机号后才能登录。'
      : '未获取到手机号授权，请重试。'
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  try {
    const loginCode = await requestWechatLoginCode()
    const response = await tokenStore.loginWithPhone({
      login_code: loginCode,
      phone_code: phoneCode,
    })

    if (response.mobile_update_required) {
      await new Promise<void>((resolve) => {
        uni.showModal({
          title: '请确认账号手机号',
          content: '本次授权手机号与账号当前绑定手机号不同，账号资料尚未变更。如需更新，请联系支持人员。',
          showCancel: false,
          complete: () => resolve(),
        })
      })
    }

    navigateAfterLogin()
  }
  catch (error) {
    errorMessage.value = getErrorMessage(error)
  }
  finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <view class="login-page flex flex-col bg-[#f1f1f1] px-6 pt-18 text-[#252b25] pb-safe">
    <view class="mt-14">
      <text class="block text-[23rpx] text-[#8a938a] tracking-wide">STYLE MATE</text>
      <text class="mt-3 block text-[48rpx] font-semibold">欢迎回来</text>
      <text class="mt-3 block text-[27rpx] text-[#68756a] leading-relaxed">
        使用微信手机号登录，查看并管理你的个人衣橱与穿搭资料。
      </text>
    </view>

    <view class="mt-12">
      <!-- #ifdef MP-WEIXIN -->
      <button
        class="phone-login-button"
        :class="{ 'is-loading': isSubmitting }"
        open-type="getPhoneNumber"
        :disabled="isSubmitting"
        @getphonenumber="handlePhoneNumber"
      >
        {{ isSubmitting ? '正在登录…' : '微信手机号一键登录' }}
      </button>
      <text v-if="errorMessage" class="mt-4 block text-center text-[24rpx] text-[#b54747] leading-relaxed">
        {{ errorMessage }}
      </text>
      <button class="guest-button mt-4" :disabled="isSubmitting" @click="continueAsGuest">
        暂不登录
      </button>
      <!-- #endif -->
      <!-- #ifndef MP-WEIXIN -->
      <text class="block text-center text-[26rpx] text-[#68756a] leading-relaxed">
        微信手机号登录仅支持微信小程序，请在微信小程序中继续。
      </text>
      <!-- #endif -->
      <text class="version-tip mt-6 block text-center text-[22rpx] text-[#899189] leading-relaxed">
        v{{ version }}
      </text>
    </view>
  </view>
</template>

<style scoped lang="scss">
.phone-login-button {
  width: 100%;
  min-height: 92rpx;
  padding: 0 24rpx;
  border: 0;
  border-radius: 48rpx;
  background: #435b49;
  color: #fff;
  font-size: 30rpx;
  font-weight: 600;
  line-height: 92rpx;
}

.phone-login-button::after {
  border: 0;
}

.phone-login-button.is-loading,
.phone-login-button[disabled] {
  opacity: 0.6;
}

.guest-button {
  width: 100%;
  min-height: 92rpx;
  padding: 0 24rpx;
  border: 2rpx solid #435b49;
  border-radius: 48rpx;
  background: transparent;
  color: #435b49;
  font-size: 30rpx;
  font-weight: 600;
  line-height: 88rpx;
}

.guest-button::after {
  border: 0;
}

.guest-button[disabled] {
  opacity: 0.6;
}
</style>
