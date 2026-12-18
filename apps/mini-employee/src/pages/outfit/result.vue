<script setup lang="ts">
import type { Garment, OutfitGenerationInput, OutfitPlanResult } from '@/api/outfit'
import { createOutfitDraft, getOutfitGeneration, getStoreGarment, isValidOutfitComposition, parseOutfitPlanResult, saveOutfit as saveOutfitAPI } from '@/api/outfit'
import GarmentImage from '@/components/GarmentImage.vue'
import { requireBusinessAccess } from '@/router/access'
import {
  clearLegacyOutfitStorage,
  getOutfitIdentityKey,
  getOutfitSessionSnapshot,
  getOutfitStorageKey,
  isSameOutfitSession,
} from './session'
import { resolveOutfitRoleLabels } from './outfit-roles'

definePage({ style: { navigationBarTitleText: '搭配方案结果' } })

interface VerifiedPlanItem {
  garment_id: number
  position: number
  reason: string
  garment: Garment
}

const taskId = ref<number | null>(null)
const taskStatus = ref('pending')
const plan = ref<OutfitPlanResult | null>(null)
const verifiedItems = ref<VerifiedPlanItem[]>([])
const errorMessage = ref('')
const planGenderLabels = { male: '男装', female: '女装' } as const
const actualRoleLabels = computed(() => resolveOutfitRoleLabels(verifiedItems.value.map(item => ({
  category: item.garment.category,
  top_role: item.garment.top_role,
}))))
const isSaving = ref(false)
const savedDraftId = ref<number | null>(null)
let pollingActive = false
let pollTimer: ReturnType<typeof setTimeout> | undefined
let pollAttempts = 0
let pollingGeneration = 0
let observedIdentity = getOutfitIdentityKey()

function parseId(value: unknown): number | null {
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
}

function generationInput(session: ReturnType<typeof getOutfitSessionSnapshot>): OutfitGenerationInput | null {
  if (!session)
    return null
  const value: unknown = uni.getStorageSync(getOutfitStorageKey('last-generation', session))
  if (!value || typeof value !== 'object')
    return null
  const input = value as Partial<OutfitGenerationInput>
  if (!input.source || typeof input.occasion_id !== 'number' || !Number.isSafeInteger(input.occasion_id) || input.occasion_id < 1 || (input.plan_gender !== 'male' && input.plan_gender !== 'female'))
    return null
  return input as OutfitGenerationInput
}

function isPollingCurrent(generation: number, session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>) {
  return pollingActive && generation === pollingGeneration && isSameOutfitSession(session)
}

async function loadTask(
  generation: number,
  session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>,
) {
  if (!isPollingCurrent(generation, session) || taskId.value === null)
    return

  pollAttempts += 1
  if (pollAttempts > 120) {
    taskStatus.value = 'failed'
    errorMessage.value = '等待任务结果超时，请返回调整条件后重试。'
    return
  }

  try {
    const task = await getOutfitGeneration(taskId.value)
    if (!isPollingCurrent(generation, session))
      return
    if (task.task_id !== taskId.value || task.is_simulated !== false) {
      taskStatus.value = 'failed'
      errorMessage.value = '服务端任务编号或真实任务标记无效，拒绝使用该结果。'
      return
    }
    taskStatus.value = task.status
    if (task.status === 'succeeded') {
      const parsed = parseOutfitPlanResult(task.result)
      if (!parsed) {
        errorMessage.value = '服务端方案结果格式无效，不能保存。'
        return
      }

      const storeId = session.storeId
      const details = await Promise.all(parsed.items.map(async (item) => {
        const response = await getStoreGarment(item.garment_id)
        if (!isPollingCurrent(generation, session))
          throw new Error('员工或门店已切换，已丢弃旧任务结果。')
        if (response.garment.id !== item.garment_id
          || response.garment.store_id !== storeId
          || (response.garment.source === 'store_product' && response.garment.sale_status !== 'available')) {
          throw new Error('方案中包含非当前门店衣物，不能使用。')
        }
        return { ...item, garment: response.garment }
      }))
      if (!isPollingCurrent(generation, session))
        return
      if (!isValidOutfitComposition(details.map(item => item.garment), parsed.plan_gender)) {
        errorMessage.value = '方案衣物不符合当前男装/女装组合规则，不能保存。'
        return
      }
      plan.value = parsed
      verifiedItems.value = details
      errorMessage.value = ''
      return
    }

    if (task.status === 'failed') {
      errorMessage.value = task.error_message || `方案生成失败（${task.error_code || '未知错误'}）。`
      return
    }
    errorMessage.value = ''
    pollTimer = setTimeout(() => loadTask(generation, session), 2000)
  }
  catch (error) {
    if (!isPollingCurrent(generation, session))
      return
    taskStatus.value = 'failed'
    errorMessage.value = error instanceof Error ? error.message : '任务状态读取失败，请重试。'
  }
}

function stopPolling() {
  pollingActive = false
  pollingGeneration += 1
  if (pollTimer)
    clearTimeout(pollTimer)
  pollTimer = undefined
}

function startPolling() {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return
  if (taskId.value === null) {
    errorMessage.value = '缺少有效的方案任务编号。'
    return
  }
  stopPolling()
  pollingActive = true
  const generation = ++pollingGeneration
  pollAttempts = 0
  void loadTask(generation, session)
}

function returnToEditor() {
  uni.navigateBack()
}

onLoad((query) => {
  clearLegacyOutfitStorage()
  taskId.value = parseId(query?.taskId)
})

watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  clearLegacyOutfitStorage()
  stopPolling()
  taskId.value = null
  taskStatus.value = 'pending'
  plan.value = null
  verifiedItems.value = []
  errorMessage.value = '员工或门店已切换，旧方案结果已清除。'
  savedDraftId.value = null
  isSaving.value = false
}, { flush: 'sync' })

onShow(startPolling)
onHide(stopPolling)
onUnload(stopPolling)

async function saveOutfit() {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return
  if (isSaving.value || !plan.value || verifiedItems.value.length !== plan.value.items.length)
    return

  isSaving.value = true
  try {
    if (savedDraftId.value === null) {
      const input = generationInput(session)
      const draft = await createOutfitDraft({
        title: 'AI 搭配 · 门店方案',
        description: plan.value.description,
        plan_gender: plan.value.plan_gender,
        conditions: input ? { ...input } : {},
        items: verifiedItems.value.map(item => ({
          garment_id: item.garment_id,
          position: item.position,
        })),
      })
      if (!isSameOutfitSession(session))
        return
      if (!Number.isSafeInteger(draft.outfit?.id) || draft.outfit.id < 1)
        throw new Error('服务端未返回有效草稿编号，方案未保存。')
      savedDraftId.value = draft.outfit.id
    }

    const response = await saveOutfitAPI(savedDraftId.value)
    if (!isSameOutfitSession(session))
      return
    uni.redirectTo({ url: `/pages/outfit/detail?id=${response.outfit_id}` })
  }
  catch (error) {
    if (!isSameOutfitSession(session))
      return
    const message = error instanceof Error ? error.message : '保存失败，方案草稿仍可重试。'
    uni.showToast({ title: message, icon: 'none' })
  }
  finally {
    isSaving.value = false
  }
}
</script>

<template>
  <view class="result-page">
    <text class="eyebrow">AI STYLING</text>
    <text class="title">方案结果</text>
    <text class="description">任务 #{{ taskId || '—' }} · {{ taskStatus }}</text>
    <view v-if="errorMessage" class="card error-card">
      <text class="card-title">{{ taskStatus === 'failed' ? '方案暂不可用' : '无法验证方案' }}</text>
      <text class="card-note">{{ errorMessage }}</text>
      <wd-button v-if="taskStatus === 'failed'" class="retry-button" size="small" variant="plain" @click="returnToEditor">
        返回调整条件后重试
      </wd-button>
    </view>
    <view v-if="plan" class="card">
      <text class="card-title">搭配说明</text>
      <text class="card-note">本次方案类型：{{ planGenderLabels[plan.plan_gender] }}</text>
      <text class="card-note">{{ plan.description }}</text>
      <view v-for="(item, index) in verifiedItems" :key="item.garment_id" class="item-row">
        <view class="item-image">
          <GarmentImage :path="item.garment.image_ref" />
        </view>
        <view class="item-copy">
          <text class="item-title">{{ item.position + 1 }}. {{ item.garment.subcategory_label || item.garment.subcategory || item.garment.category_label || item.garment.category || `门店衣物 #${item.garment_id}` }}</text>
          <text v-if="actualRoleLabels[index]" class="item-note">本次穿着角色：{{ actualRoleLabels[index] }}</text>
          <text class="item-note">{{ [item.garment.color_label || item.garment.color, item.reason].filter(Boolean).join(' · ') }}</text>
        </view>
      </view>
    </view>
    <view v-else-if="!errorMessage" class="card">
      <text class="card-title">正在等待方案结果</text>
      <text class="card-note">任务状态由服务端返回；成功后会再次核对每件衣物的门店归属。</text>
    </view>
    <wd-button v-if="plan" class="save-button" type="primary" size="large" round :loading="isSaving" :disabled="isSaving" @click="saveOutfit">
      {{ isSaving ? '正在保存…' : '确认并保存方案 ↗' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.result-page {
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
.error-card {
  border: 1px solid #f1d9d3;
}
.retry-button {
  margin-top: 20rpx;
}
.item-row {
  display: flex;
  align-items: flex-start;
  gap: 18rpx;
  padding: 20rpx 0;
  border-top: 1rpx solid #f0f1ec;
}
.item-image {
  flex-shrink: 0;
  width: 100rpx;
  height: 100rpx;
}
.item-copy {
  display: flex;
  flex: 1;
  min-width: 0;
  flex-direction: column;
}
.item-title {
  font-size: 26rpx;
  font-weight: 600;
}
.item-note {
  margin-top: 8rpx;
  color: #818a81;
  font-size: 23rpx;
  line-height: 1.5;
}
.save-button {
  position: fixed;
  right: 32rpx;
  bottom: calc(24px + env(safe-area-inset-bottom));
  left: 32rpx;
  width: auto;
  margin: 0;
  --wot-button-primary-bg: #435b49;
}
</style>
