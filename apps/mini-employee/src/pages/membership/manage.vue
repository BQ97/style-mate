<script setup lang="ts">
import type { EmployeeJoinRequest, EmployeeMember, EmployeeMembershipCurrent } from '@/api/types/membership'
import {
  approveJoinRequest,
  createStoreInvitation,
  getStoreJoinRequests,
  getStoreMembers,
  rejectJoinRequest,
  removeStoreMember,
} from '@/api/membership'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'

definePage({ style: { navigationBarTitleText: '成员管理' } })

const tokenStore = useTokenStore()
const branchStore = useBranchStore()
const userStore = useUserStore()
const isManager = ref(false)
const loading = ref(false)
const busy = ref(false)
const activeTab = ref<'members' | 'requests'>('members')
const members = ref<EmployeeMember[]>([])
const requests = ref<EmployeeJoinRequest[]>([])
const totalCount = ref(0)
const currentPage = ref(1)
const lastPage = ref(1)

async function loadList(page = 1, append = false) {
  loading.value = true
  try {
    if (activeTab.value === 'members') {
      const result = await getStoreMembers({ current_page: page, per_page: 50 })
      members.value = append ? [...members.value, ...result.data] : result.data
      totalCount.value = result.total
      currentPage.value = result.current_page
      lastPage.value = result.last_page
    }
    else {
      const result = await getStoreJoinRequests({ current_page: page, per_page: 50 })
      requests.value = append ? [...requests.value, ...result.data] : result.data
      totalCount.value = result.total
      currentPage.value = result.current_page
      lastPage.value = result.last_page
    }
  }
  catch (error) {
    const code = typeof error === 'object' && error !== null && 'code' in error ? error.code : undefined
    const statusCode = typeof error === 'object' && error !== null && 'statusCode' in error ? error.statusCode : undefined
    if (code === 403 || statusCode === 403) {
      isManager.value = false
      branchStore.clearBranch()
      uni.navigateBack()
    }
  }
  finally {
    loading.value = false
  }
}

async function loadManagerContext() {
  isManager.value = false
  if (!tokenStore.updateNowTime().hasLogin) {
    uni.reLaunch({ url: '/pages/login/index' })
    return
  }
  try {
    const context: EmployeeMembershipCurrent = await tokenStore.refreshEmployeeContext()
    if (!context.membership || context.membership.role !== 'store_manager') {
      uni.showToast({ title: '仅当前门店店长可管理成员', icon: 'none' })
      uni.navigateBack()
      return
    }
    isManager.value = true
    await loadList()
  }
  catch {
    branchStore.clearBranch()
    uni.navigateBack()
  }
}

function selectTab(tab: 'members' | 'requests') {
  if (activeTab.value === tab || busy.value || loading.value)
    return
  activeTab.value = tab
  void loadList(1)
}

function loadMore() {
  if (loading.value || currentPage.value >= lastPage.value)
    return
  void loadList(currentPage.value + 1, true)
}

async function createInvitation() {
  if (!isManager.value || busy.value)
    return
  busy.value = true
  try {
    const expiresAt = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString()
    const invitation = await createStoreInvitation(expiresAt)
    uni.setClipboardData({
      data: invitation.token,
      success: () => uni.showModal({
        title: '邀请已创建并复制',
        content: `有效期至：${new Date(invitation.expires_at).toLocaleString()}`,
        showCancel: false,
      }),
      fail: () => uni.showModal({
        title: '邀请已创建',
        content: `请保存此一次性凭证：${invitation.token}`,
        showCancel: false,
      }),
    })
  }
  catch {
    // 请求层会展示服务端错误，不显示伪造的邀请成功状态。
  }
  finally {
    busy.value = false
  }
}

async function decideRequest(request: EmployeeJoinRequest, decision: 'approve' | 'reject') {
  if (!isManager.value || busy.value)
    return
  const action = decision === 'approve' ? '批准' : '拒绝'
  const confirmation = await uni.showModal({
    title: `确认${action}申请？`,
    content: `${request.name} 的加入申请将被${action}。`,
    confirmText: action,
  })
  if (!confirmation.confirm)
    return
  busy.value = true
  try {
    if (decision === 'approve')
      await approveJoinRequest(request.id)
    else
      await rejectJoinRequest(request.id)
    await loadList(1)
  }
  catch {
    // 请求层会展示重复审批、失权等真实服务端错误。
  }
  finally {
    busy.value = false
  }
}

async function removeMember(member: EmployeeMember) {
  if (!isManager.value || busy.value || !member.employee)
    return
  const confirmation = await uni.showModal({
    title: '移除门店成员？',
    content: `确认移除 ${member.employee.nickname || member.employee.name || member.name}？`,
    confirmText: '移除',
    confirmColor: '#b04d4d',
  })
  if (!confirmation.confirm)
    return
  busy.value = true
  try {
    await removeStoreMember(member.employee_id)
    await loadList(1)
  }
  catch {
    // 服务端负责阻止跨店移除或移除唯一店长。
  }
  finally {
    busy.value = false
  }
}

onShow(loadManagerContext)
</script>

<template>
  <view class="manage-page">
    <text class="eyebrow">STORE TEAM</text>
    <text class="title">成员管理</text>
    <text class="description">只展示服务端确认的当前门店成员与待审申请；所有写入操作由服务端再次校验权限。</text>
    <view v-if="isManager" class="card">
      <view class="tab-row">
        <text :class="{ active: activeTab === 'members' }" @click="selectTab('members')">成员</text>
        <text :class="{ active: activeTab === 'requests' }" @click="selectTab('requests')">待审申请</text>
      </view>
      <view v-if="loading" class="empty-title">
        正在读取服务端记录…
      </view>
      <view v-else-if="activeTab === 'members' && members.length" class="record-list">
        <view v-for="member in members" :key="member.id" class="record">
          <view class="record-copy">
            <text class="record-name">{{ member.employee?.nickname || member.employee?.name || member.name }}</text>
            <text class="record-note">
              {{ member.employee?.role === 'store_manager' ? '店长' : '员工' }} · {{ member.employee?.status === 'active' ? '账号正常' : '账号不可用' }}
            </text>
          </view>
          <wd-button
            v-if="member.employee_id !== userStore.userInfo.userId"
            size="small"
            variant="plain"
            :disabled="busy"
            @click="removeMember(member)"
          >
            移除
          </wd-button>
        </view>
      </view>
      <view v-else-if="activeTab === 'requests' && requests.length" class="record-list">
        <view v-for="request in requests" :key="request.id" class="record request-record">
          <view class="record-copy">
            <text class="record-name">{{ request.employee?.nickname || request.employee?.name || request.name }}</text>
            <text class="record-note">申请加入 · {{ request.created_at }}</text>
          </view>
          <view class="record-actions">
            <wd-button size="small" type="primary" :disabled="busy" @click="decideRequest(request, 'approve')">
              批准
            </wd-button>
            <wd-button size="small" variant="plain" :disabled="busy" @click="decideRequest(request, 'reject')">
              拒绝
            </wd-button>
          </view>
        </view>
      </view>
      <text v-else class="empty-title">{{ activeTab === 'members' ? '暂无有效成员' : '暂无待审申请' }}</text>
      <text v-if="!loading" class="empty-note">共 {{ totalCount }} 条记录（当前页最多 50 条）</text>
      <wd-button
        v-if="currentPage < lastPage"
        size="small"
        variant="plain"
        :loading="loading"
        :disabled="loading"
        @click="loadMore"
      >
        加载更多
      </wd-button>
    </view>
    <view v-else class="card">
      <text class="empty-title">正在核验当前门店权限</text>
      <text class="empty-note">非本店店长不会读取成员列表。</text>
    </view>
    <wd-button v-if="isManager" class="invite-button" type="primary" size="large" round :loading="busy" :disabled="busy" @click="createInvitation">
      创建 24 小时有效邀请
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.manage-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 170rpx;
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
.description {
  display: block;
  margin-top: 12rpx;
  color: #818a81;
  font-size: 26rpx;
  line-height: 1.5;
}
.card {
  margin-top: 28rpx;
  padding: 28rpx 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.tab-row {
  display: flex;
  gap: 32rpx;
  padding-bottom: 28rpx;
  border-bottom: 1rpx solid #eef1ee;
}
.tab-row text {
  color: #8b948b;
  font-size: 26rpx;
}
.tab-row .active {
  color: #435b49;
  font-weight: 600;
}
.record-list {
  display: flex;
  flex-direction: column;
}
.record {
  min-height: 100rpx;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18rpx;
  border-bottom: 1rpx solid #eef1ee;
}
.record:last-child {
  border-bottom: 0;
}
.record-copy {
  min-width: 0;
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8rpx;
}
.record-name {
  overflow: hidden;
  font-size: 27rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.record-note {
  color: #818a81;
  font-size: 22rpx;
}
.record-actions {
  display: flex;
  gap: 8rpx;
}
.empty-title {
  display: block;
  margin-top: 42rpx;
  text-align: center;
  font-size: 28rpx;
}
.empty-note {
  display: block;
  margin: 14rpx 0 38rpx;
  text-align: center;
  color: #818a81;
  font-size: 24rpx;
  line-height: 1.6;
}
.invite-button {
  position: fixed;
  right: 32rpx;
  bottom: calc(24px + env(safe-area-inset-bottom));
  left: 32rpx;
  width: auto;
  margin: 0;
  --wot-button-primary-bg: #435b49;
}
</style>
