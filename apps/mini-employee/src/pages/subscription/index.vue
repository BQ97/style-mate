<script setup lang="ts">
import type { SubscriptionCurrent, SubscriptionOrder, SubscriptionPlan } from '@/api/subscription'
import {
  createSubscriptionOrder,
  getSubscriptionCurrent,
  getSubscriptionOrder,
  listSubscriptionOrders,
  listSubscriptionPlans,
  simulateSubscriptionPayment,
} from '@/api/subscription'
import { useBranchStore, useTokenStore } from '@/store'
import { requireBusinessAccess } from '@/router/access'

definePage({ style: { navigationBarTitleText: '门店订阅' } })

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const current = ref<SubscriptionCurrent | null>(null)
const plans = ref<SubscriptionPlan[]>([])
const orders = ref<SubscriptionOrder[]>([])
const pendingOrder = ref<SubscriptionOrder | null>(null)
const currentPage = ref(1)
const lastPage = ref(1)
const loading = ref(false)
const acting = ref(false)
const pageError = ref('')
const actionError = ref('')
const manager = computed(() => branchStore.currentBranch?.role === 'store_manager')
const sessionKey = computed(() => `${tokenStore.validToken}:${branchStore.currentBranch?.id || ''}`)

let active = false
let generation = 0
let idempotencyAttempt: { planId: number, key: string } | null = null

function isCurrent(epoch: number, key: string) {
  return active && epoch === generation && key === sessionKey.value
}

function makeIdempotencyKey() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
    const random = Math.floor(Math.random() * 16)
    return (character === 'x' ? random : (random % 4) + 8).toString(16)
  })
}

function errorText(error: unknown, fallback: string) {
  return error && typeof error === 'object' && 'message' in error && typeof error.message === 'string'
    ? error.message
    : fallback
}

async function loadPage(page = 1) {
  if (!requireBusinessAccess())
    return
  const epoch = ++generation
  const key = sessionKey.value
  loading.value = true
  pageError.value = ''
  try {
    const [subscription, catalog, orderPage] = await Promise.all([
      getSubscriptionCurrent(),
      listSubscriptionPlans(),
      listSubscriptionOrders(page),
    ])
    if (!isCurrent(epoch, key))
      return
    current.value = subscription
    plans.value = catalog
    orders.value = orderPage.data
    currentPage.value = orderPage.current_page
    lastPage.value = orderPage.last_page
    pendingOrder.value = null
    if (subscription.pending_order) {
      const listed = orderPage.data.find(order => order.id === subscription.pending_order?.id)
      pendingOrder.value = listed || await getSubscriptionOrder(subscription.pending_order.id)
      if (!isCurrent(epoch, key))
        return
    }
    idempotencyAttempt = null
  }
  catch (error) {
    if (isCurrent(epoch, key))
      pageError.value = errorText(error, '订阅信息加载失败，请重试。')
  }
  finally {
    if (isCurrent(epoch, key))
      loading.value = false
  }
}

async function confirmPayment() {
  const result = await uni.showModal({
    title: '模拟支付确认',
    content: '当前使用模拟支付，不会扣款。确认后将按服务端订单结果激活或续订门店权益。',
    confirmText: '确认模拟支付',
  })
  return result.confirm
}

async function applyPayment(order: SubscriptionOrder, epoch: number, key: string) {
  const updated = await simulateSubscriptionPayment(order.id, true)
  if (!isCurrent(epoch, key))
    return
  pendingOrder.value = updated.status === 'paid' ? null : updated
  if (updated.status === 'paid') {
    uni.showToast({ title: '模拟支付成功，正在核验订阅状态', icon: 'none' })
    await loadPage(currentPage.value)
  }
  else {
    actionError.value = '模拟支付未成功；订阅尚未激活，可重试支付。'
    await loadPage(currentPage.value)
  }
}

async function buyPlan(plan: SubscriptionPlan) {
  if (!manager.value || acting.value || pendingOrder.value || !requireBusinessAccess())
    return
  if (current.value?.active && current.value.plan?.plan_id !== plan.id) {
    actionError.value = '当前阶段不支持更换套餐，请选择当前套餐续订。'
    return
  }
  acting.value = true
  actionError.value = ''
  const epoch = generation
  const key = sessionKey.value
  try {
    if (!await confirmPayment() || !isCurrent(epoch, key) || !requireBusinessAccess())
      return
    if (!idempotencyAttempt || idempotencyAttempt.planId !== plan.id)
      idempotencyAttempt = { planId: plan.id, key: makeIdempotencyKey() }
    const order = await createSubscriptionOrder(plan.id, idempotencyAttempt.key)
    if (!isCurrent(epoch, key))
      return
    pendingOrder.value = order.status === 'paid' ? null : order
    if (order.status === 'paid') {
      await loadPage(currentPage.value)
      return
    }
    await applyPayment(order, epoch, key)
  }
  catch (error) {
    if (isCurrent(epoch, key)) {
      actionError.value = errorText(error, '订阅订单处理失败，请重试。')
      await loadPage(currentPage.value)
    }
  }
  finally {
    acting.value = false
  }
}

async function resumePayment() {
  if (!manager.value || acting.value || !pendingOrder.value || !requireBusinessAccess())
    return
  acting.value = true
  actionError.value = ''
  const epoch = generation
  const key = sessionKey.value
  try {
    if (!await confirmPayment() || !isCurrent(epoch, key) || !requireBusinessAccess())
      return
    await applyPayment(pendingOrder.value, epoch, key)
  }
  catch (error) {
    if (isCurrent(epoch, key))
      actionError.value = errorText(error, '模拟支付失败，请重试。')
  }
  finally {
    acting.value = false
  }
}

function orderStatusText(status: SubscriptionOrder['status']) {
  return { pending: '待支付', failed: '支付失败', paid: '已支付' }[status]
}

function subscriptionStatusText(status: SubscriptionCurrent['status']) {
  return { none: '未订阅', pending_payment: '待支付', active: '有效', expired: '已过期' }[status]
}

watch(sessionKey, () => {
  generation++
  current.value = null
  plans.value = []
  orders.value = []
  pendingOrder.value = null
  acting.value = false
  idempotencyAttempt = null
  pageError.value = ''
  actionError.value = ''
})

onShow(() => {
  active = true
  void loadPage()
})
onHide(() => {
  active = false
  generation++
  acting.value = false
  current.value = null
  plans.value = []
  orders.value = []
  pendingOrder.value = null
  idempotencyAttempt = null
})
onUnload(() => {
  active = false
  generation++
})
</script>

<template>
  <view class="subscription-page">
    <text class="eyebrow">STORE SUBSCRIPTION</text>
    <text class="title">门店订阅</text>
    <text class="description">{{ branchStore.currentBranch?.name || '当前门店' }} · 套餐仅供本店员工使用</text>

    <view class="card">
      <text class="card-title">当前权益</text>
      <text v-if="loading && !current" class="card-note">正在读取门店订阅…</text>
      <template v-else-if="current">
        <text class="status">{{ subscriptionStatusText(current.status) }} · {{ current.plan?.name || '暂无有效套餐' }}</text>
        <text v-if="current.expires_at" class="card-note">到期时间：{{ current.expires_at }}</text>
        <text v-if="current.active" class="card-note">有效订阅可创建搭配方案、假人展示图和试穿任务。</text>
        <text v-else class="card-note">未订阅或已过期时，衣橱维护与衣物识别仍可使用。</text>
      </template>
      <text v-if="pageError" class="error">{{ pageError }}</text>
      <wd-button size="small" variant="plain" :disabled="loading" @click="loadPage(currentPage)">
        {{ loading ? '正在刷新…' : '刷新状态' }}
      </wd-button>
    </view>

    <view v-if="pendingOrder" class="card">
      <text class="card-title">待处理订单 #{{ pendingOrder.id }}</text>
      <text class="card-note">{{ pendingOrder.plan.name }} · {{ orderStatusText(pendingOrder.status) }}</text>
      <text class="card-note">金额：{{ pendingOrder.currency === 'CNY' ? '￥' : '' }}{{ pendingOrder.amount }} {{ pendingOrder.currency }}</text>
      <wd-button
        v-if="manager"
        type="primary"
        size="small"
        :loading="acting"
        :disabled="acting"
        @click="resumePayment"
      >
        {{ pendingOrder.status === 'failed' ? '重试模拟支付' : '继续模拟支付' }}
      </wd-button>
      <text v-else class="card-note">仅门店店长可完成模拟支付。</text>
    </view>

    <view class="card">
      <text class="card-title">订阅套餐</text>
      <text class="card-note">购买和续订使用模拟支付，不会扣款；服务端收到成功支付后才生效。</text>
      <text v-if="!loading && !plans.length" class="card-note">当前没有已发布的可购买套餐。</text>
      <view v-for="plan in plans" :key="plan.id" class="plan">
        <text class="plan-name">{{ plan.name }}</text>
        <text class="plan-price">{{ plan.currency === 'CNY' ? '￥' : '' }}{{ plan.display_price }} · {{ plan.duration_label }}</text>
        <text v-if="plan.description" class="card-note">{{ plan.description }}</text>
        <text v-for="benefit in plan.benefits" :key="benefit" class="benefit">• {{ benefit }}</text>
        <text v-if="current?.active && current.plan?.plan_id !== plan.id" class="card-note">当前阶段不支持更换套餐。</text>
        <wd-button
          v-if="manager"
          size="small"
          type="primary"
          :loading="acting"
          :disabled="acting || loading || Boolean(pendingOrder) || Boolean(current?.active && current.plan?.plan_id !== plan.id)"
          @click="buyPlan(plan)"
        >
          {{ current?.active ? '购买并续订' : '购买套餐' }}
        </wd-button>
        <text v-else class="card-note">店长可购买或续订；员工可查看订阅状态。</text>
      </view>
    </view>

    <view class="card">
      <text class="card-title">门店订阅订单</text>
      <text v-if="!orders.length && !loading" class="card-note">暂无订单。</text>
      <view v-for="order in orders" :key="order.id" class="order-row">
        <view>
          <text class="plan-name">#{{ order.id }} · {{ order.plan.name }}</text>
          <text class="card-note">{{ orderStatusText(order.status) }} · {{ order.created_at }}</text>
        </view>
        <text>{{ order.currency === 'CNY' ? '￥' : '' }}{{ order.amount }}</text>
      </view>
      <view class="pagination">
        <wd-button size="small" variant="plain" :disabled="loading || currentPage <= 1" @click="loadPage(currentPage - 1)">
          上一页
        </wd-button>
        <text>{{ currentPage }} / {{ lastPage }}</text>
        <wd-button size="small" variant="plain" :disabled="loading || currentPage >= lastPage" @click="loadPage(currentPage + 1)">
          下一页
        </wd-button>
      </view>
      <text v-if="actionError" class="error">{{ actionError }}</text>
    </view>
  </view>
</template>

<style scoped lang="scss">
.subscription-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 100rpx;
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
.description,
.card-note {
  display: block;
  margin-top: 14rpx;
  color: #68756a;
  font-size: 25rpx;
  line-height: 1.6;
}
.card {
  margin-top: 28rpx;
  padding: 28rpx 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.card-title,
.plan-name {
  display: block;
  font-size: 29rpx;
  font-weight: 600;
}
.status,
.plan-price {
  display: block;
  margin-top: 18rpx;
  font-size: 28rpx;
  font-weight: 600;
}
.plan {
  margin-top: 22rpx;
  padding-top: 22rpx;
  border-top: 1px solid #eef1ee;
}
.benefit {
  display: block;
  margin-top: 10rpx;
  color: #526554;
  font-size: 24rpx;
}
.plan .wd-button,
.card > .wd-button {
  margin-top: 20rpx;
}
.order-row,
.pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
  margin-top: 18rpx;
}
.pagination {
  justify-content: center;
  flex-wrap: wrap;
}
.pagination text {
  color: #68756a;
  font-size: 24rpx;
}
.error {
  display: block;
  margin-top: 16rpx;
  color: #a34747;
  font-size: 24rpx;
  line-height: 1.5;
}
</style>
