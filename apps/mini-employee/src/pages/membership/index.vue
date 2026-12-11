<script setup lang="ts">
import type { EmployeeMembershipCurrent } from '@/api/types/membership'
import { acceptStoreInvitation, applyForMembership, leaveCurrentStore } from '@/api/membership'
import { useTokenStore, useUserStore } from '@/store'

definePage({ style: { navigationBarTitleText: '门店成员状态' } })

const tokenStore = useTokenStore()
const userStore = useUserStore()
const isGuest = computed(() => !tokenStore.updateNowTime().hasLogin)
const loading = ref(false)
const submitting = ref(false)
const loaded = ref(false)
const membershipData = ref<EmployeeMembershipCurrent | null>(null)
const storeId = ref('')
const applicantName = ref(userStore.userInfo.nickname || '')
const invitationCode = ref('')
const currentStatus = computed(() => {
  if (!loaded.value)
    return loading.value ? '正在核验成员关系…' : '成员关系无法核验'
  if (membershipData.value?.membership)
    return '有效成员'
  if (membershipData.value?.application)
    return '待审批'
  return '暂无有效成员关系'
})

async function loadMembership() {
  if (isGuest.value) {
    uni.reLaunch({ url: '/pages/login/index' })
    return
  }
  loading.value = true
  loaded.value = false
  membershipData.value = null
  try {
    membershipData.value = await tokenStore.refreshEmployeeContext()
    loaded.value = true
  }
  catch {
    membershipData.value = null
    loaded.value = false
  }
  finally {
    loading.value = false
  }
}

async function submitApplication() {
  const parsedStoreId = Number(storeId.value.trim())
  if (!Number.isSafeInteger(parsedStoreId) || parsedStoreId <= 0 || !applicantName.value.trim()) {
    uni.showToast({ title: '请填写有效门店编号和申请姓名', icon: 'none' })
    return
  }
  if (submitting.value)
    return
  submitting.value = true
  try {
    await applyForMembership({ store_id: parsedStoreId, name: applicantName.value.trim() })
    await loadMembership()
  }
  catch {
    // 请求层会展示服务端错误，不能把失败申请标记为成功。
  }
  finally {
    submitting.value = false
  }
}

async function acceptInvitation() {
  const token = invitationCode.value.trim()
  if (token.length < 32 || token.length > 128) {
    uni.showToast({ title: '请填写有效的邀请凭证', icon: 'none' })
    return
  }
  if (submitting.value)
    return
  submitting.value = true
  try {
    await acceptStoreInvitation(token)
    await loadMembership()
    if (membershipData.value?.membership) {
      uni.reLaunch({ url: '/pages/index/index' })
    }
  }
  catch {
    // 过期、已使用或冲突的邀请由服务端返回错误。
  }
  finally {
    submitting.value = false
  }
}

async function leaveStore() {
  if (!membershipData.value?.membership || submitting.value)
    return
  const confirmation = await uni.showModal({
    title: '确认离开门店？',
    content: '离店后将立即失去该门店衣橱和搭配权限。',
    confirmText: '确认离店',
    confirmColor: '#b04d4d',
  })
  if (!confirmation.confirm)
    return

  submitting.value = true
  try {
    await leaveCurrentStore()
    await loadMembership()
  }
  catch {
    // 离店成功状态只由服务端响应确认。
  }
  finally {
    submitting.value = false
  }
}

onShow(loadMembership)
</script>

<template>
  <view class="member-page">
    <text class="eyebrow">STORE MEMBERSHIP</text>
    <text class="title">门店成员状态</text>
    <view class="card">
      <text class="card-title">{{ currentStatus }}</text>
      <text v-if="membershipData?.membership" class="card-note">
        {{ membershipData.membership.store.name }} · {{ membershipData.membership.role === 'store_manager' ? '店长' : '员工' }}
      </text>
      <text v-else-if="membershipData?.application" class="card-note">
        {{ membershipData.application.store?.name || `门店 ${membershipData.application.store_id}` }} · 申请人：{{ membershipData.application.name }}
      </text>
      <text v-else class="card-note">
        {{ loaded ? '只有服务端确认有效成员关系后，才能读取门店衣物和方案。拒绝或离店后的历史状态目前不由成员状态接口返回。' : '未能读取服务端成员关系；不会使用缓存门店信息开放访问。' }}
      </text>
      <wd-button v-if="!loaded && !loading && !isGuest" class="card-action" size="small" variant="plain" @click="loadMembership">
        重新核验
      </wd-button>
    </view>
    <view v-if="loaded && !membershipData?.membership && !membershipData?.application" class="card">
      <text class="card-title">申请加入门店</text>
      <wd-input v-model="storeId" class="input-row" label="门店编号" placeholder="请输入门店编号" />
      <wd-input v-model="applicantName" label="申请姓名" placeholder="请输入姓名" />
      <wd-button class="card-action" type="primary" size="small" :loading="submitting" :disabled="loading || submitting" @click="submitApplication">
        提交真实申请
      </wd-button>
    </view>
    <view v-if="loaded && !membershipData?.membership" class="card">
      <text class="card-title">接受店长邀请</text>
      <wd-input v-model="invitationCode" class="input-row" label="邀请凭证" placeholder="请输入有效邀请凭证" />
      <wd-button class="card-action" size="small" variant="plain" :loading="submitting" :disabled="loading || submitting" @click="acceptInvitation">
        接受邀请
      </wd-button>
    </view>
    <view v-if="membershipData?.membership" class="card">
      <text class="card-title">离店</text>
      <text class="card-note">离店请求将由服务端校验；门店创建者须先完成店长交接。</text>
      <wd-button class="card-action" size="small" variant="plain" :loading="submitting" :disabled="submitting" @click="leaveStore">
        确认离店
      </wd-button>
    </view>
  </view>
</template>

<style scoped lang="scss">
.member-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 120rpx;
  box-sizing: border-box;
  color: #252b25;
  background: #f1f1f1;
}
.eyebrow {
  display: block;
  color: #8a938a;
  font-size: 23rpx;
  letter-spacing: 2rpx;
}
.title {
  display: block;
  margin-top: 14rpx;
  font-size: 40rpx;
  font-weight: 650;
}
.card {
  margin-top: 28rpx;
  padding: 28rpx 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.card-title {
  display: block;
  font-size: 29rpx;
  font-weight: 600;
}
.card-note {
  display: block;
  margin-top: 14rpx;
  color: #818a81;
  font-size: 25rpx;
  line-height: 1.6;
}
.input-row {
  margin-top: 18rpx;
}
.card-action {
  margin-top: 22rpx;
}
</style>
