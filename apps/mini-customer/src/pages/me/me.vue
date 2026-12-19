<script setup lang="ts">
import { useTokenStore, useUserStore } from '@/store'
import { HttpErrorType } from '@/http/tools/enum'

definePage({ style: { navigationBarTitleText: '我的', navigationBarBackgroundColor: '#f1f1f1' } })

const userStore = useUserStore()
const tokenStore = useTokenStore()
const isLoading = ref(false)
const loadError = ref('')
const profile = computed(() => userStore.userInfo)
const displayName = computed(() => profile.value?.nickname || profile.value?.name || '穿衣伴侣用户')
const mobile = computed(() => {
  const value = profile.value?.mobile
  return value && /^\d{11}$/.test(value)
    ? `${value.slice(0, 3)}****${value.slice(-4)}`
    : value || ''
})

async function loadProfile() {
  if (!tokenStore.ensureValidSession() || isLoading.value)
    return
  const sessionToken = tokenStore.validToken
  isLoading.value = true
  loadError.value = ''
  try {
    await userStore.fetchUserInfo()
    if (!tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken)
      return
  }
  catch (error) {
    if (error && typeof error === 'object' && 'type' in error && error.type === HttpErrorType.Auth)
      return
    loadError.value = error && typeof error === 'object' && 'message' in error && typeof error.message === 'string'
      ? error.message
      : '资料加载失败，请稍后重试。'
  }
  finally {
    isLoading.value = false
  }
}

onShow(() => {
  void loadProfile()
})

function openPage(path: string) {
  if (path === '/pages/wardrobe/index') {
    uni.switchTab({ url: path })
    return
  }
  uni.navigateTo({ url: path })
}

async function logout() {
  const confirmed = await new Promise<boolean>((resolve) => {
    uni.showModal({
      title: '退出登录',
      content: '退出后需要重新授权微信手机号才能查看个人资料。',
      success: result => resolve(result.confirm),
      fail: () => resolve(false),
    })
  })
  if (!confirmed)
    return
  try {
    await tokenStore.logout()
    uni.showToast({ title: '已退出登录', icon: 'success' })
  }
  catch {
    uni.showToast({ title: '已清除本机登录态，服务端退出未确认', icon: 'none' })
  }
  finally {
    uni.reLaunch({ url: '/pages/index/index' })
  }
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] px-4 pt-5 text-[#252b25] pb-safe">
    <view
      v-if="tokenStore.hasLogin" class="mb-4 flex items-center justify-between rounded-[18rpx] bg-white p-5"
      @click="openPage('/pages/me/profile')"
    >
      <view>
        <text class="block text-[34rpx] font-semibold">{{ displayName }}</text>
        <text class="mt-2 block text-[25rpx] text-[#68756a]">{{ mobile || (isLoading ? '正在读取资料…' : '查看个人资料') }}</text>
      </view>
      <text class="text-[25rpx] text-[#68756a]">资料 ›</text>
    </view>
    <view v-else class="mb-4 rounded-[18rpx] bg-white p-5">
      <text class="block text-[29rpx] font-semibold">登录后管理你的穿搭</text>
      <wd-button class="mt-4" size="small" type="primary" @click="openPage('/pages/login/index')">
        登录
      </wd-button>
    </view>

    <view v-if="loadError" class="mb-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#b54747]">{{ loadError }}</text>
      <wd-button class="mt-3" size="small" variant="plain" @click="loadProfile">
        重试
      </wd-button>
    </view>

    <view class="overflow-hidden rounded-[18rpx] bg-white">
      <wd-cell title="我的衣橱" is-link center @click="openPage('/pages/wardrobe/index')" />
      <wd-cell title="我的搭配" is-link center border @click="openPage('/pages/outfit/saved-list')" />
      <wd-cell title="穿搭偏好" is-link center border @click="openPage('/pages/outfit/preferences')" />
      <button class="feedback-button" open-type="feedback">
        <wd-cell title="意见反馈" is-link center border />
      </button>
      <wd-cell title="当前版本" value="v1.0.0" center border />
    </view>

    <wd-button v-if="tokenStore.hasLogin" class="logout-button mt-6 w-full" variant="plain" @click="logout">
      退出登录
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.logout-button {
  --wot-button-plain-color: #6f756f;
  --wot-button-plain-border-color: #d9ddd9;
  --wot-button-plain-bg: #f1f1f1;
}

.feedback-button {
  display: block;
  width: 100%;
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  font-family: inherit;
  line-height: inherit;
  text-align: left;
}

.feedback-button::after {
  border: 0;
}
</style>
