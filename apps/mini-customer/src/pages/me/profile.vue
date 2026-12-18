<script setup lang="ts">
import { useDialog } from '@wot-ui/ui/composables'
import type { CustomerProfileUpdate } from '@/api/customer'
import { updateCustomerPhone, updateCustomerProfile } from '@/api/customer'
import { publicImageUrl } from '@/api/customer-image'
import type { DefaultCustomerSubject } from '@/api/try-on'
import {
  getCustomerSubject,
  getDefaultCustomerSubject,
  setProfileDefaultCustomerSubject,
  uploadCustomerSubject,
} from '@/api/try-on'
import { useTokenStore, useUserStore } from '@/store'
import { HttpErrorType } from '@/http/tools/enum'

definePage({ style: { navigationBarTitleText: '个人资料', navigationBarBackgroundColor: '#f1f1f1' } })

const userStore = useUserStore()
const tokenStore = useTokenStore()
const isLoading = ref(false)
const isSaving = ref(false)
const isUploadingPhoto = ref(false)
const errorMessage = ref('')
const name = ref('')
const nickname = ref('')
const gender = ref<'male' | 'female' | ''>('')
const profile = computed(() => userStore.userInfo)
const defaultSubject = ref<DefaultCustomerSubject | null>(null)
const dialog = useDialog()
const mobile = computed(() => {
  const value = profile.value?.mobile
  if (!value)
    return '未提供'
  return /^\d{11}$/.test(value)
    ? `${value.slice(0, 3)}****${value.slice(-4)}`
    : value
})
const genderLabel = computed(() => gender.value === 'male' ? '男' : gender.value === 'female' ? '女' : '未设置')
const defaultSubjectUrl = computed(() => {
  if (!defaultSubject.value?.image_url)
    return ''
  try {
    return publicImageUrl(import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || '', defaultSubject.value.image_url)
  }
  catch {
    return ''
  }
})
let photoTimer: ReturnType<typeof setTimeout> | undefined
let photoRevision = 0
let choosingPhoto = false

interface PhoneNumberEvent {
  detail: {
    code?: string
    errMsg?: string
  }
}

watch(profile, (customer) => {
  if (customer) {
    name.value = customer.name || ''
    nickname.value = customer.nickname || ''
    gender.value = customer.gender || ''
  }
  else {
    name.value = ''
    nickname.value = ''
    gender.value = ''
  }
})
watch(() => profile.value?.id, () => {
  defaultSubject.value = null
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
    const revision = userStore.getProfileRevision()
    const subject = await getDefaultCustomerSubject()
    if (!tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken || revision !== userStore.getProfileRevision())
      return
    defaultSubject.value = subject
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

async function saveProfile(data: CustomerProfileUpdate) {
  if (!profile.value || !tokenStore.ensureValidSession() || isSaving.value)
    return
  const profileAtStart = profile.value
  const revision = userStore.getProfileRevision()
  const sessionToken = tokenStore.validToken
  isSaving.value = true
  errorMessage.value = ''
  try {
    const response = await updateCustomerProfile(data)
    const updatedProfile = { ...profileAtStart, ...response.customer }
    if (!tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken || !userStore.setUserInfoIfCurrent(updatedProfile, revision))
      return
    uni.showToast({ title: '资料已保存', icon: 'success' })
  }
  catch (error) {
    if (!isAuthError(error))
      errorMessage.value = message(error)
  }
  finally {
    isSaving.value = false
  }
}

async function editField(field: 'name' | 'nickname') {
  if (isSaving.value)
    return
  const title = field === 'name' ? '修改姓名' : '修改昵称'
  const current = field === 'name' ? name.value : nickname.value
  try {
    const result = await dialog.prompt({
      title,
      inputValue: current,
      inputProps: { placeholder: '请输入内容', maxlength: 30 },
      showCancelButton: true,
      confirmButtonText: '确认',
      cancelButtonText: '取消',
    })
    if (result.action !== 'confirm')
      return
    const value = typeof result.value === 'string' ? result.value.trim() : ''
    await saveProfile(field === 'name' ? { name: value || null } : { nickname: value || null })
  }
  catch (error) {
    if (!isAuthError(error))
      errorMessage.value = message(error)
  }
}

function editGender() {
  if (isSaving.value)
    return
  uni.showActionSheet({
    title: '请选择性别',
    itemList: ['男', '女', '取消'],
    success(result) {
      if (result.tapIndex === 0)
        void saveProfile({ gender: 'male' })
      else if (result.tapIndex === 1)
        void saveProfile({ gender: 'female' })
    },
  })
}

function showPhoneDialog() {
  if (isSaving.value)
    return
  void dialog.confirm({
    title: '变更手机号',
    msg: '一年内最多变更 3 次。',
    showCancelButton: true,
    confirmButtonProps: {
      text: '授权手机号',
      openType: 'getPhoneNumber',
      onGetphonenumber: handlePhoneNumber,
    },
    cancelButtonText: '取消',
  })
}

async function handlePhoneNumber(event: PhoneNumberEvent) {
  const phoneCode = event.detail?.code
  if (!phoneCode) {
    errorMessage.value = event.detail?.errMsg?.includes('deny')
      ? '需要授权微信手机号才能变更。'
      : '未获取到手机号授权，请重试。'
    return
  }
  if (!profile.value || !tokenStore.ensureValidSession() || isSaving.value)
    return
  const profileAtStart = profile.value
  const revision = userStore.getProfileRevision()
  const sessionToken = tokenStore.validToken
  isSaving.value = true
  errorMessage.value = ''
  try {
    const response = await updateCustomerPhone(phoneCode)
    const updatedProfile = { ...profileAtStart, ...response.customer }
    if (!tokenStore.ensureValidSession() || tokenStore.validToken !== sessionToken || !userStore.setUserInfoIfCurrent(updatedProfile, revision))
      return
    uni.showToast({ title: '手机号已变更', icon: 'success' })
  }
  catch (error) {
    if (!isAuthError(error))
      errorMessage.value = message(error)
  }
  finally {
    isSaving.value = false
  }
}

function stopPhotoPolling() {
  if (photoTimer) {
    clearTimeout(photoTimer)
    photoTimer = undefined
  }
}

function activePhoto(start: string, revision: number, request: number) {
  return tokenStore.ensureValidSession()
    && tokenStore.validToken === start
    && request === photoRevision
    && revision === userStore.getProfileRevision()
}

function handleChosenPhoto(filePath: string, size: number, start: string, revision: number, request: number) {
  if (!filePath || !Number.isSafeInteger(size) || size <= 0 || size > 10 * 1024 * 1024) {
    errorMessage.value = '请选择不超过 10 MB 的本人照片'
    return
  }
  void uploadPersonalPhoto(filePath, start, revision, request)
}

function choosePersonalPhoto() {
  if (isUploadingPhoto.value || !tokenStore.ensureValidSession())
    return
  const start = tokenStore.validToken
  const revision = userStore.getProfileRevision()
  const request = ++photoRevision
  errorMessage.value = ''
  choosingPhoto = true
  // #ifdef MP-WEIXIN
  uni.chooseMedia({
    count: 1,
    mediaType: ['image'],
    success(result) {
      choosingPhoto = false
      if (!activePhoto(start, revision, request))
        return
      const file = result.tempFiles[0]
      if (file)
        handleChosenPhoto(file.tempFilePath, file.size, start, revision, request)
    },
    fail() {
      choosingPhoto = false
      if (activePhoto(start, revision, request))
        errorMessage.value = '未能选择本人照片，请重试'
    },
  })
  // #endif
  // #ifndef MP-WEIXIN
  uni.chooseImage({
    count: 1,
    success(result) {
      choosingPhoto = false
      if (!activePhoto(start, revision, request))
        return
      const file = result.tempFiles[0]
      const filePath = result.tempFilePaths[0]
      if (file && filePath)
        handleChosenPhoto(filePath, file.size, start, revision, request)
    },
    fail() {
      choosingPhoto = false
      if (activePhoto(start, revision, request))
        errorMessage.value = '未能选择本人照片，请重试'
    },
  })
  // #endif
}

async function uploadPersonalPhoto(filePath: string, start: string, revision: number, request: number) {
  isUploadingPhoto.value = true
  try {
    const subject = await uploadCustomerSubject(filePath)
    if (!activePhoto(start, revision, request))
      return
    await handleSubjectResult(subject, start, revision, request)
  }
  catch (error) {
    if (activePhoto(start, revision, request))
      errorMessage.value = message(error)
  }
  finally {
    if (activePhoto(start, revision, request))
      isUploadingPhoto.value = false
  }
}

async function handleSubjectResult(subject: Awaited<ReturnType<typeof uploadCustomerSubject>>, start: string, revision: number, request: number) {
  if (!activePhoto(start, revision, request))
    return
  if (subject.status === 'succeeded') {
    await applyDefaultSubject(subject.subject_id, start, revision, request)
  }
  else if (subject.status === 'failed') {
    errorMessage.value = subject.error_message || '本人照片分析失败，请重试'
  }
  else {
    photoTimer = setTimeout(() => {
      photoTimer = undefined
      void pollSubject(subject.subject_id, start, revision, request)
    }, 2000)
  }
}

async function pollSubject(subjectId: number, start: string, revision: number, request: number) {
  try {
    const subject = await getCustomerSubject(subjectId)
    if (!activePhoto(start, revision, request))
      return
    await handleSubjectResult(subject, start, revision, request)
  }
  catch (error) {
    if (activePhoto(start, revision, request))
      errorMessage.value = message(error)
  }
}

async function applyDefaultSubject(subjectId: number, start: string, revision: number, request: number) {
  try {
    const current = await getDefaultCustomerSubject()
    if (!activePhoto(start, revision, request))
      return
    const result = await setProfileDefaultCustomerSubject(subjectId, current.subject_id)
    if (activePhoto(start, revision, request))
      defaultSubject.value = result
    if (activePhoto(start, revision, request))
      uni.showToast({ title: '本人照片已设为默认本人照片', icon: 'success' })
  }
  catch (error) {
    if (activePhoto(start, revision, request))
      errorMessage.value = message(error)
  }
}

onHide(() => {
  if (!choosingPhoto) {
    photoRevision++
    stopPhotoPolling()
  }
})
onUnload(() => {
  choosingPhoto = false
  photoRevision++
  stopPhotoPolling()
})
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
    <view v-else-if="profile" class="overflow-hidden rounded-[18rpx] bg-white">
      <wd-cell title="昵称" :value="nickname || '未设置'" is-link center @click="editField('nickname')" />
      <wd-cell title="姓名" :value="name || '未设置'" is-link center border @click="editField('name')" />
      <wd-cell title="手机号" :value="mobile" is-link center border @click="showPhoneDialog" />
      <wd-cell title="性别" :value="genderLabel" is-link center border @click="editGender" />
      <wd-cell title="个人照片" is-link center border @click="choosePersonalPhoto">
        <view class="flex items-center justify-end gap-2">
          <image
            v-if="defaultSubjectUrl"
            class="h-[72rpx] w-[72rpx] rounded-full bg-[#f7f7f3]"
            :src="defaultSubjectUrl"
            mode="aspectFill"
          />
          <text class="text-[#68756a]">
            {{ isUploadingPhoto ? '上传分析中…' : defaultSubjectUrl ? '重新上传' : '上传本人照片' }}
          </text>
        </view>
      </wd-cell>
      <text v-if="errorMessage" class="mt-3 block text-[#b54747]">{{ errorMessage }}</text>
    </view>
    <view v-else class="rounded-[18rpx] bg-white p-4">
      请先登录查看个人资料。
    </view>
    <wd-dialog />
  </view>
</template>
