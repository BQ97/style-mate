<script setup lang="ts">
import { updateCustomerProfile } from '@/api/customer'
import { useTokenStore, useUserStore } from '@/store'
import { HttpErrorType } from '@/http/tools/enum'

definePage({ style: { navigationBarTitleText: '个人资料', navigationBarBackgroundColor: '#f1f1f1' } })

const userStore = useUserStore()
const tokenStore = useTokenStore()
const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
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

function message(error: unknown) {
  return error && typeof error === 'object' && 'message' in error && typeof error.message === 'string'
    ? error.message
    : '请求失败，请稍后重试。'
}

function isAuthError(error: unknown) {
  return !!error && typeof error === 'object' && 'type' in error && error.type === HttpErrorType.Auth
}

async function loadProfile() {
  if (!tokenStore.ensureValidSession() || isLoading.value)
    return
  const sessionToken = tokenStore.validToken
  isLoading.value = true
  errorMessage.value = ''
  try {
    const customer = await userStore.fetchUserInfo()
    if (!customer || !tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken)
      return
    name.value = customer.name || ''
    nickname.value = customer.nickname || ''
    gender.value = customer.gender || ''
  }
  catch (error) {
    if (!isAuthError(error))
      errorMessage.value = message(error)
  }
  finally {
    isLoading.value = false
  }
}

onShow(() => {
  void loadProfile()
})

async function saveProfile() {
  if (!profile.value || !tokenStore.ensureValidSession() || isSaving.value)
    return
  const profileAtStart = profile.value
  const revision = userStore.getProfileRevision()
  const sessionToken = tokenStore.validToken
  isSaving.value = true
  errorMessage.value = ''
  try {
    const response = await updateCustomerProfile({ name: name.value.trim() || null, nickname: nickname.value.trim() || null, gender: gender.value || null })
    const updatedProfile = { ...profileAtStart, ...response.customer }
    if (!tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken || !userStore.setUserInfoIfCurrent(updatedProfile, revision))
      return
    uni.showToast({ title: '资料已保存', icon: 'success' })
    uni.navigateBack()
  }
  catch (error) {
    if (!isAuthError(error))
      errorMessage.value = message(error)
  }
  finally {
    isSaving.value = false
  }
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 text-[#252b25]">
    <view v-if="isLoading" class="rounded-[18rpx] bg-white p-5 text-center text-[#68756a]">
      正在读取个人资料…
    </view>
    <view v-else-if="errorMessage && !profile" class="rounded-[18rpx] bg-white p-5">
      <text class="text-[#b54747]">{{ errorMessage }}</text>
      <wd-button class="mt-4" size="small" type="primary" @click="loadProfile">
        重试
      </wd-button>
    </view>
    <view v-else-if="profile" class="rounded-[18rpx] bg-white p-4">
      <wd-cell title="顾客编号" :value="String(profile.id)" />
      <wd-cell title="手机号" :value="profile.mobile || '未提供'" />
      <wd-input v-model="name" label="姓名" placeholder="选填" clearable />
      <wd-input v-model="nickname" label="昵称" placeholder="选填" clearable />
      <text class="mt-3 block text-[24rpx] text-[#68756a]">账号性别仅用于默认选中方案类型，可在每次搭配时更改。</text>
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
      <text v-if="errorMessage" class="mt-3 block text-[#b54747]">{{ errorMessage }}</text>
      <wd-button class="mt-5 w-full" type="primary" :loading="isSaving" :disabled="isSaving" @click="saveProfile">
        保存资料
      </wd-button>
    </view>
    <view v-else class="rounded-[18rpx] bg-white p-4">
      请先登录查看个人资料。
    </view>
  </view>
</template>
