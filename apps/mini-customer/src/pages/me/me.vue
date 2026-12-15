<script setup lang="ts">
import { updateCustomerProfile } from '@/api/customer'
import { IMAGE_PRIVACY_NOTICE } from '@/api/customer-image'
import { useTokenStore, useUserStore } from '@/store'
import { HttpErrorType } from '@/http/tools/enum'

definePage({
  style: {
    navigationBarTitleText: '个人资料',
    navigationBarBackgroundColor: '#f1f1f1',
  },
})

const userStore = useUserStore()
const tokenStore = useTokenStore()
const isLoading = ref(false)
const isSaving = ref(false)
const loadError = ref('')
const name = ref('')
const nickname = ref('')
const gender = ref<'male' | 'female' | ''>('')

const profile = computed(() => userStore.userInfo)

watch(profile, (customer) => {
  if (!customer) {
    name.value = ''
    nickname.value = ''
    gender.value = ''
  }
})

function getErrorMessage(error: unknown) {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string') {
    return error.message
  }
  return '请求失败，请稍后重试。'
}

function isAuthError(error: unknown) {
  return error
    && typeof error === 'object'
    && 'type' in error
    && error.type === HttpErrorType.Auth
}

async function loadProfile() {
  if (!tokenStore.ensureValidSession() || isLoading.value) {
    return
  }

  const sessionToken = tokenStore.validToken
  isLoading.value = true
  loadError.value = ''
  try {
    const customer = await userStore.fetchUserInfo()
    if (!customer || !tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken) {
      return
    }
    name.value = customer.name || ''
    nickname.value = customer.nickname || ''
    gender.value = customer.gender || ''
  }
  catch (error) {
    if (!isAuthError(error)) {
      loadError.value = getErrorMessage(error)
    }
  }
  finally {
    isLoading.value = false
  }
}

onShow(() => {
  void loadProfile()
})

async function saveProfile() {
  if (!profile.value || !tokenStore.ensureValidSession() || isSaving.value) {
    return
  }

  const profileAtStart = profile.value
  const profileRevision = userStore.getProfileRevision()
  const sessionToken = tokenStore.validToken
  isSaving.value = true
  loadError.value = ''
  try {
    const response = await updateCustomerProfile({
      name: name.value.trim() || null,
      nickname: nickname.value.trim() || null,
      gender: gender.value || null,
    })
    const updatedProfile = {
      ...profileAtStart,
      ...response.customer,
    }
    if (
      !tokenStore.ensureValidSession()
      || tokenStore.validToken !== sessionToken
      || !userStore.setUserInfoIfCurrent(updatedProfile, profileRevision)
    ) {
      return
    }
    uni.showToast({ title: '资料已保存', icon: 'success' })
  }
  catch (error) {
    if (!isAuthError(error)) {
      loadError.value = getErrorMessage(error)
    }
  }
  finally {
    isSaving.value = false
  }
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
  if (!confirmed) {
    return
  }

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

function retryLoad() {
  void loadProfile()
}

function openPreferences() {
  uni.navigateTo({ url: '/pages/outfit/preferences' })
}

function openPage(path: string) {
  uni.navigateTo({ url: path })
}
</script>

<template>
  <view class="me-page min-h-screen bg-[#f1f1f1] px-4 pt-5 text-[#252b25] pb-safe">
    <view class="mb-4 rounded-[18rpx] bg-white p-5">
      <text class="block text-[22rpx] text-[#8a938a] tracking-wide">CUSTOMER PROFILE</text>
      <text class="mt-2 block text-[34rpx] font-semibold">个人资料</text>
      <text class="mt-2 block text-[24rpx] text-[#68756a]">资料仅来自当前登录顾客账号。</text>
    </view>

    <view v-if="isLoading" class="rounded-[18rpx] bg-white p-5 text-center text-[26rpx] text-[#68756a]">
      正在读取个人资料…
    </view>

    <view v-else-if="loadError && !profile" class="rounded-[18rpx] bg-white p-5">
      <text class="block text-[25rpx] text-[#b54747] leading-relaxed">{{ loadError }}</text>
      <wd-button class="mt-4" type="primary" size="small" @click="retryLoad">
        重试
      </wd-button>
    </view>

    <view v-else-if="profile" class="rounded-[18rpx] bg-white p-4">
      <wd-cell title="顾客编号" :value="String(profile.id)" />
      <wd-cell title="手机号" :value="profile.mobile || '未提供'" />
      <wd-input v-model="name" label="姓名" placeholder="选填" clearable />
      <wd-input v-model="nickname" label="昵称" placeholder="选填" clearable />
      <text class="mt-3 block text-[24rpx] text-[#68756a]">账号性别用于默认选中方案类型，不限制本次选择，也不影响衣物访问权限。</text>
      <view class="mt-2 flex gap-2">
        <wd-button size="small" :variant="gender === 'male' ? 'base' : 'plain'" type="primary" @click="gender = 'male'">
          男
        </wd-button>
        <wd-button size="small" :variant="gender === 'female' ? 'base' : 'plain'" type="primary" @click="gender = 'female'">
          女
        </wd-button>
        <wd-button size="small" :variant="gender === '' ? 'base' : 'plain'" @click="gender = ''">
          未设置
        </wd-button>
      </view>
      <text v-if="loadError" class="mt-3 block text-[24rpx] text-[#b54747] leading-relaxed">
        {{ loadError }}
      </text>
      <wd-button class="mt-5 w-full" type="primary" :loading="isSaving" :disabled="isSaving" @click="saveProfile">
        保存资料
      </wd-button>
      <wd-button class="mt-3 w-full" variant="plain" :disabled="isLoading || isSaving" @click="retryLoad">
        刷新资料
      </wd-button>
      <wd-button class="mt-3 w-full" variant="plain" @click="openPreferences">
        穿搭偏好
      </wd-button>
    </view>

    <view v-else-if="!tokenStore.hasLogin" class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx]">请先登录查看个人资料。</text>
      <wd-button class="mt-3" size="small" type="primary" @click="openPage('/pages/login/index')">
        登录
      </wd-button>
    </view>

    <view class="mt-4 overflow-hidden rounded-[18rpx] bg-white">
      <wd-cell title="我的搭配与收藏" label="查看已保存方案，在列表中选择收藏" is-link center @click="openPage('/pages/outfit/saved-list')" />
      <wd-cell title="本人试穿与历史" label="查看本人试穿任务和历史" is-link center border @click="openPage('/pages/try-on/index')" />
      <wd-cell title="穿搭偏好" is-link center border @click="openPreferences" />
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4 text-[24rpx] text-[#68756a] leading-relaxed">
      <text class="block font-semibold">图片隐私提示</text>
      <text class="mt-2 block">{{ IMAGE_PRIVACY_NOTICE }}</text>
      <text class="mt-2 block">本人试穿需要主动上传照片；假人展示图并非本人试穿效果。</text>
    </view>

    <wd-button v-if="tokenStore.hasLogin" class="logout-button mt-6 w-full" type="danger" variant="plain" @click="logout">
      退出登录
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.logout-button {
  --wot-button-danger-color: #a63e3e;
  --wot-button-danger-border: #d6a5a5;
}
</style>
