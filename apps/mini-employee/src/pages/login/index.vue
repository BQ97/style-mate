<script setup lang="ts">
import packageInfo from '../../../package.json'
import { useBranchStore, useTokenStore } from '@/store'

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
const branchStore = useBranchStore()
const loading = ref(false)
const version = packageInfo.version

async function handlePhoneAuthorization(event: PhoneAuthorizationEvent) {
  const phoneCode = event.detail.code
  if (!phoneCode) {
    if (event.detail.errMsg?.includes('deny')) {
      uni.showToast({ title: '需要授权手机号才能登录', icon: 'none' })
    }
    else if (event.detail.errMsg) {
      uni.showToast({ title: '未能获取手机号授权，请重试', icon: 'none' })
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
    uni.reLaunch({ url: branchStore.currentBranch ? '/pages/index/index' : '/pages/membership/index' })
  }
  catch (error) {
    const code = typeof error === 'object' && error !== null && 'code' in error ? error.code : undefined
    const statusCode = typeof error === 'object' && error !== null && 'statusCode' in error ? error.statusCode : undefined
    if (code === 403 || statusCode === 403) {
      uni.showToast({ title: '员工账号已停用，请联系门店管理员', icon: 'none' })
    }
    else if (code === 409 || statusCode === 409) {
      uni.showToast({ title: '微信账号与手机号绑定不一致，请联系管理员', icon: 'none' })
    }
    else if (code === 501 || statusCode === 501) {
      uni.showToast({ title: '登录服务暂未实现，请联系管理员', icon: 'none' })
    }
    else if (typeof error === 'object' && error !== null && 'message' in error && typeof error.message === 'string') {
      uni.showToast({ title: error.message, icon: 'none' })
    }
    else {
      uni.showToast({ title: '登录失败，请检查网络后重试', icon: 'none' })
    }
  }
  finally {
    loading.value = false
  }
}

function showWechatOnlyMessage() {
  uni.showToast({ title: '请在微信小程序中使用手机号授权登录', icon: 'none' })
}

function continueAsGuest() {
  if (loading.value)
    return
  if (!tokenStore.updateNowTime().hasLogin)
    tokenStore.clearSession()
  uni.switchTab({
    url: '/pages/index/index',
    fail: () => uni.showToast({ title: '返回首页失败，请重试', icon: 'none' }),
  })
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
      <button class="guest-button" :disabled="loading" @click="continueAsGuest">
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
.brand-logo {
  width: 150rpx;
  height: 150rpx;
}
.brand-name {
  margin-top: 22rpx;
  color: #435b49;
  font-size: 34rpx;
  font-weight: 600;
  letter-spacing: 3rpx;
}
.actions {
  width: 100%;
  margin-top: 112rpx;
  display: flex;
  flex-direction: column;
  gap: 22rpx;
}
.phone-login-button {
  width: 100%;
  height: 96rpx;
  margin: 0;
  padding: 0 26rpx;
  box-sizing: border-box;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 0;
  border-radius: 50rpx;
  color: #fff;
  background: #435b49;
  font-size: 29rpx;
  font-weight: 600;
  line-height: 96rpx;
  box-shadow: 0 8rpx 18rpx #354a3826;
}
.phone-login-button::after {
  border: 0;
}
.phone-login-button[disabled] {
  opacity: 0.72;
}
.guest-button {
  width: 100%;
  height: 96rpx;
  margin: 0;
  border-radius: 50rpx;
  color: #435b49;
  background: #e5e9df;
  font-size: 29rpx;
  line-height: 96rpx;
}
.guest-button::after {
  border: 0;
}
.guest-button[disabled] {
  opacity: 0.72;
}
.version-tip {
  margin-top: auto;
  padding-top: 48rpx;
  color: #9aa098;
  font-size: 21rpx;
  letter-spacing: 1rpx;
}
</style>
