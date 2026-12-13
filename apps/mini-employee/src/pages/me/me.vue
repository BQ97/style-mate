<script setup lang="ts">
import type { EmployeeMembershipCurrent, EmployeeProfileResponse } from '@/api/types/membership'
import { getEmployeeProfile, updateEmployeeProfile } from '@/api/membership'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'

definePage({ style: { navigationBarTitleText: '个人' } })

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const leaving = ref(false)
const profileLoading = ref(false)
const profileSaving = ref(false)
const profileLoaded = ref(false)
const profile = ref<EmployeeProfileResponse | null>(null)
const membershipContext = ref<EmployeeMembershipCurrent | null>(null)
const nameDraft = ref('')
const nicknameDraft = ref('')
const isGuest = computed(() => !tokenStore.updateNowTime().hasLogin)
const displayName = computed(() => isGuest.value ? '未登录' : profile.value?.employee.nickname || profile.value?.employee.name || '员工')
const displayRole = computed(() => {
  if (isGuest.value)
    return '未登录'
  if (!profileLoaded.value)
    return '身份核验中'
  return branchStore.currentBranch?.role === 'store_manager' ? '店长' : '员工'
})
const avatarInitial = computed(() => displayName.value.slice(0, 1))
const memberStatus = computed(() => {
  if (membershipContext.value?.membership)
    return '有效成员'
  if (membershipContext.value?.application)
    return '待审批'
  return profileLoaded.value ? '暂无有效门店关系' : '未核验'
})

async function loadProfile() {
  if (isGuest.value) {
    profileLoaded.value = true
    profile.value = null
    membershipContext.value = null
    return
  }
  profileLoading.value = true
  profileLoaded.value = false
  profile.value = null
  membershipContext.value = null
  branchStore.clearBranch()
  try {
    membershipContext.value = await tokenStore.refreshEmployeeContext()
    profile.value = await getEmployeeProfile()
    nameDraft.value = profile.value.employee.name || ''
    nicknameDraft.value = profile.value.employee.nickname || ''
    profileLoaded.value = true
  }
  catch {
    profile.value = null
    membershipContext.value = null
  }
  finally {
    profileLoading.value = false
  }
}

async function saveProfile() {
  if (!profile.value || profileSaving.value)
    return
  const updates: { name?: string | null, nickname?: string | null } = {}
  if (nameDraft.value.trim() !== (profile.value.employee.name || ''))
    updates.name = nameDraft.value.trim() || null
  if (nicknameDraft.value.trim() !== (profile.value.employee.nickname || ''))
    updates.nickname = nicknameDraft.value.trim() || null
  if (!Object.keys(updates).length) {
    uni.showToast({ title: '资料没有变化', icon: 'none' })
    return
  }
  profileSaving.value = true
  try {
    const result = await updateEmployeeProfile(updates)
    profile.value.employee.name = result.employee.name
    profile.value.employee.nickname = result.employee.nickname
    userStore.setUserInfo({
      ...userStore.userInfo,
      nickname: result.employee.nickname || result.employee.name || '员工',
    })
    uni.showToast({ title: '资料已更新', icon: 'success' })
  }
  catch {
    // 请求层会展示校验或网络错误，旧资料保持不变。
  }
  finally {
    profileSaving.value = false
  }
}

function retryProfile() {
  void loadProfile()
}

function openMemberStatus() {
  uni.navigateTo({
    url: tokenStore.updateNowTime().hasLogin ? '/pages/membership/index' : '/pages/login/index',
    fail: () => uni.showToast({ title: '页面打开失败，请重试', icon: 'none' }),
  })
}

function openHelp() {
  uni.navigateTo({ url: '/pages/help/index' })
}

function openSavedOutfits() {
  uni.navigateTo({ url: '/pages/outfit/index' })
}

function openSubscription() {
  uni.navigateTo({ url: '/pages/subscription/index' })
}

function openManage() {
  uni.navigateTo({ url: '/pages/membership/manage' })
}

async function handleLogout() {
  if (isGuest.value) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (leaving.value)
    return
  leaving.value = true
  try {
    await tokenStore.logout()
    uni.reLaunch({ url: '/pages/login/index' })
  }
  catch {
    if (!tokenStore.updateNowTime().hasLogin) {
      uni.reLaunch({ url: '/pages/login/index' })
    }
    else {
      uni.showToast({ title: '退出失败，请检查网络后重试', icon: 'none' })
    }
  }
  finally {
    leaving.value = false
  }
}

onShow(loadProfile)
</script>

<template>
  <view class="me-page">
    <view class="account-card">
      <view class="profile" @click="openMemberStatus">
        <view class="avatar">
          {{ avatarInitial }}
        </view>
        <view class="profile-copy">
          <text class="name">{{ profileLoading ? '正在读取员工资料…' : displayName }}</text>
          <text class="role">{{ profileLoaded ? branchStore.currentBranch?.name || '暂无当前门店' : '门店状态核验中' }} · {{ displayRole }}</text>
        </view>
        <text class="arrow">›</text>
      </view>
      <wd-cell title="成员状态" :value="isGuest ? '请先登录' : memberStatus" is-link center border @click="openMemberStatus" />
      <view v-if="profile" class="profile-fields">
        <wd-input v-model="nameDraft" label="姓名" placeholder="请输入真实姓名" />
        <wd-input v-model="nicknameDraft" label="昵称" placeholder="请输入昵称" />
        <text class="mobile-text">手机号：{{ profile.employee.mobile || '未提供' }}（由微信授权维护）</text>
        <wd-button class="save-profile-button" type="primary" size="small" :loading="profileSaving" :disabled="profileSaving || profileLoading" @click="saveProfile">
          保存资料
        </wd-button>
      </view>
      <view v-else-if="!profileLoading && !isGuest && !profileLoaded" class="profile-error">
        <text>无法读取员工资料，未显示本地缓存身份。</text>
        <wd-button size="small" variant="plain" @click="retryProfile">
          重新读取
        </wd-button>
      </view>
    </view>
    <view v-if="!isGuest" class="menu-list">
      <wd-cell v-if="profileLoaded && branchStore.currentBranch?.role === 'store_manager'" title="员工管理" is-link center @click="openManage" />
      <wd-cell title="门店订阅" is-link center @click="openSubscription" />
      <wd-cell v-if="!isGuest" title="已保存方案" is-link center @click="openSavedOutfits" />
      <wd-cell v-if="!isGuest" title="使用帮助" is-link center @click="openHelp" />
      <wd-cell v-if="!isGuest" title="隐私说明" is-link center @click="openHelp" />
    </view>
    <view class="logout">
      <wd-button type="danger" variant="plain" size="large" block :round="false" :loading="leaving" @click="handleLogout">
        {{ isGuest ? '前往登录' : '退出登录' }}
      </wd-button>
    </view>
  </view>
</template>

<style scoped lang="scss">
.me-page {
  --wot-cell-bg: #fff;
  --wot-cell-bg-active: #f5f7f5;
  --wot-cell-title-color: #252b25;
  --wot-cell-value-color: #68756a;
  --wot-cell-arrow-color: #98a098;
  --wot-cell-border-color: #eef1ee;
  --wot-cell-padding: 28rpx 24rpx;
  --wot-cell-title-font-size: 28rpx;
  --wot-cell-value-font-size: 24rpx;
  --wot-button-danger-color: #68756a;
  --wot-button-danger-color-active: #536157;
  --wot-button-danger-plain-bg: #fff;
  --wot-button-danger-plain-border: #d6dbd6;
  --wot-button-danger-plain-bg-active: #f5f7f5;
  --wot-button-danger-plain-border-active: #bac2ba;
  --wot-button-height-large: 48px;
  --wot-button-radius-main: 18rpx;
  padding: 34rpx 32rpx 150rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
}
.account-card,
.menu-list {
  overflow: hidden;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.profile {
  min-height: 144rpx;
  padding: 0 24rpx;
  display: flex;
  align-items: center;
  gap: 20rpx;
}
.avatar {
  flex: none;
  width: 82rpx;
  height: 82rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: #e5e9df;
  color: #455448;
  font-size: 32rpx;
}
.profile-copy {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 10rpx;
}
.profile-fields {
  padding: 8rpx 24rpx 24rpx;
  border-top: 1rpx solid #eef1ee;
}
.mobile-text {
  display: block;
  margin-top: 18rpx;
  color: #818a81;
  font-size: 23rpx;
}
.save-profile-button {
  margin-top: 20rpx;
}
.profile-error {
  padding: 20rpx 24rpx;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  color: #818a81;
  font-size: 23rpx;
}
.name {
  font-size: 32rpx;
  font-weight: 600;
}
.role {
  font-size: 24rpx;
  color: #68756a;
}
.arrow {
  font-size: 38rpx;
  color: #98a098;
}
.menu-list {
  margin-top: 28rpx;
}
.logout {
  margin-top: 38rpx;
}
</style>
