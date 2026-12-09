<script setup lang="ts">
import packageInfo from '../../../package.json'
import { useTokenStore } from '@/store/token'

definePage({
  style: {
    navigationBarTitleText: '员工登录',
    navigationBarBackgroundColor: '#f1f1f1',
  },
})

interface PhoneAuthorizationEvent {
  detail: {
    code?: string
    errMsg?: string
  }
}

const tokenStore = useTokenStore()
const loading = ref(false)
const version = packageInfo.version

async function handlePhoneAuthorization(event: PhoneAuthorizationEvent) {
  const phoneCode = event.detail.code
  if (!phoneCode) {
    if (event.detail.errMsg?.includes('deny')) {
      uni.showToast({ title: '需要授权手机号才能登录', icon: 'none' })
    }
    return
  }

  if (loading.value)
    return

  loading.value = true
  try {
    const result = await tokenStore.loginWithWechatPhone(phoneCode)
    if (result.mobile_update_required) {
      await uni.showModal({
        title: '手机号待更新',
        content: '授权手机号与员工档案不一致，请联系管理员更新绑定。',
        showCancel: false,
      })
    }
    uni.reLaunch({ url: '/pages/index/index' })
  }
  catch {
    // 登录错误已由 store 提示，保留页面供用户重试。
  }
  finally {
    loading.value = false
  }
}

function showWechatOnlyMessage() {
  uni.showToast({ title: '请在微信小程序中使用手机号授权登录', icon: 'none' })
}

function skipLogin() {
  if (getCurrentPages().length > 1) {
    uni.navigateBack()
    return
  }

  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<template>
  <view class="login-page">
    <view class="brand">
      <image class="brand-logo" src="/static/logo.svg" mode="aspectFit" />
      <text class="brand-name">穿衣伴侣</text>
    </view>

    <view class="actions">
      <!-- #ifdef MP-WEIXIN -->
      <button
        class="phone-login-button"
        open-type="getPhoneNumber"
        :disabled="loading"
        @getphonenumber="handlePhoneAuthorization"
      >
        {{ loading ? '正在登录…' : '微信手机号一键登录' }}
      </button>
      <!-- #endif -->
      <!-- #ifndef MP-WEIXIN -->
      <button class="phone-login-button" @click="showWechatOnlyMessage">
        微信手机号一键登录
      </button>
      <!-- #endif -->
      <button class="skip-button" @click="skipLogin">
        暂不登录
      </button>
    </view>

    <text class="version-tip">v{{ version }}</text>
  </view>
</template>

<style scoped lang="scss">
.login-page {
  padding: calc(44rpx + env(safe-area-inset-top)) 48rpx calc(32rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  align-items: center;
  color: #252b25;
  background: #f1f1f1;
}
.brand {
  margin-top: 120rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
}
.brand-logo { width: 150rpx; height: 150rpx; }
.brand-name { margin-top: 22rpx; color: #435b49; font-size: 34rpx; font-weight: 600; letter-spacing: 3rpx; }
.actions { width: 100%; margin-top: 112rpx; display: flex; flex-direction: column; gap: 22rpx; }
.phone-login-button { width: 100%; height: 96rpx; margin: 0; padding: 0 26rpx; box-sizing: border-box; display: flex; align-items: center; justify-content: center; border: 0; border-radius: 50rpx; color: #fff; background: #435b49; font-size: 29rpx; font-weight: 600; line-height: 96rpx; box-shadow: 0 8rpx 18rpx #354a3826; }
.phone-login-button::after { border: 0; }
.phone-login-button[disabled] { opacity: 0.72; }
.skip-button { width: 100%; height: 84rpx; margin: 0; padding: 0 26rpx; box-sizing: border-box; border: 1px solid #d7ddd6; border-radius: 44rpx; color: #68756a; background: transparent; font-size: 27rpx; line-height: 82rpx; }
.skip-button::after { border: 0; }
.version-tip { margin-top: auto; padding-top: 48rpx; color: #9aa098; font-size: 21rpx; letter-spacing: 1rpx; }
</style>
