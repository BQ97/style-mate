<script setup lang="ts">
import { fetchPrivateImage } from '@/api/images'
import { createMannequinRender, getMannequinRender, getOutfit } from '@/api/outfit'
import { requireBusinessAccess } from '@/router/access'
import {
  clearLegacyOutfitStorage,
  createMannequinTaskRecoveryRecord,
  getMannequinTaskStorageKey,
  getOutfitIdentityKey,
  getOutfitSessionSnapshot,
  isSameOutfitSession,
  parseMannequinTaskRecoveryRecord,
} from './session'

definePage({ style: { navigationBarTitleText: '假人展示图' } })

const outfitId = ref<number | null>(null)
const outfitTitle = ref('')
const hasImageRef = ref(false)
const imageDataUrl = ref('')
const previewError = ref('')
const taskId = ref<number | null>(null)
const taskStatus = ref('')
const errorMessage = ref('')
const loading = ref(false)
const creating = ref(false)
let pollingActive = false
let pageActive = false
let pollTimer: ReturnType<typeof setTimeout> | undefined
let pollAttempts = 0
let previewRequest = 0
let outfitRequestGeneration = 0
let pollingGeneration = 0
let createGeneration = 0
let observedIdentity = getOutfitIdentityKey()

function parseId(value: unknown): number | null {
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
}

function isOutfitRequestCurrent(
  generation: number,
  session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>,
) {
  return pageActive
    && generation === outfitRequestGeneration
    && isSameOutfitSession(session)
}

async function loadPrivatePreview(
  fileRef: string,
  session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>,
) {
  const requestId = ++previewRequest
  imageDataUrl.value = ''
  previewError.value = '正在读取授权展示图…'
  try {
    const dataUrl = await fetchPrivateImage(fileRef)
    if (!pageActive || requestId !== previewRequest || !isSameOutfitSession(session))
      return
    imageDataUrl.value = dataUrl
    previewError.value = ''
  }
  catch (error) {
    if (!pageActive || requestId !== previewRequest || !isSameOutfitSession(session))
      return
    previewError.value = error instanceof Error ? error.message : '展示图读取失败，请重试'
  }
}

async function loadOutfit(session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>) {
  const generation = ++outfitRequestGeneration
  previewRequest += 1
  imageDataUrl.value = ''
  previewError.value = ''
  if (outfitId.value === null) {
    errorMessage.value = '缺少有效的已保存方案编号。'
    return
  }

  loading.value = true
  errorMessage.value = ''
  try {
    const response = await getOutfit(outfitId.value)
    if (!isOutfitRequestCurrent(generation, session))
      return false
    if (response.outfit.status !== 'saved') {
      errorMessage.value = '只有已保存方案可以生成假人展示图。'
      return false
    }
    outfitTitle.value = response.outfit.title || `方案 #${response.outfit.id}`
    hasImageRef.value = Boolean(response.outfit.mannequin_image_ref)
    if (response.outfit.mannequin_image_ref) {
      await loadPrivatePreview(response.outfit.mannequin_image_ref, session)
    }
    else {
      previewRequest += 1
      imageDataUrl.value = ''
      previewError.value = ''
    }
    return isOutfitRequestCurrent(generation, session)
  }
  catch (error) {
    if (!isOutfitRequestCurrent(generation, session))
      return false
    errorMessage.value = error instanceof Error ? error.message : '方案读取失败'
    return false
  }
  finally {
    if (generation === outfitRequestGeneration)
      loading.value = false
  }
}

function restoreTaskId(session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>) {
  if (!outfitId.value)
    return
  const key = getMannequinTaskStorageKey(session, outfitId.value)
  const value: unknown = uni.getStorageSync(key)
  const restoredTaskId = parseMannequinTaskRecoveryRecord(value, session, outfitId.value)
  if (value !== undefined && restoredTaskId === null)
    uni.removeStorageSync(key)
  taskId.value = restoredTaskId
  taskStatus.value = taskId.value ? 'pending' : ''
}

function isPollingCurrent(
  generation: number,
  session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>,
) {
  return pollingActive && pageActive && generation === pollingGeneration && isSameOutfitSession(session)
}

async function pollTask(
  generation: number,
  session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>,
) {
  if (!isPollingCurrent(generation, session) || taskId.value === null)
    return

  pollAttempts += 1
  if (pollAttempts > 120) {
    taskStatus.value = 'failed'
    errorMessage.value = '等待展示图任务超时，可以重新发起图像任务。'
    return
  }

  try {
    const task = await getMannequinRender(taskId.value)
    if (!isPollingCurrent(generation, session))
      return
    if (task.task_id !== taskId.value || task.outfit_id !== outfitId.value || task.is_simulated !== false) {
      taskStatus.value = 'failed'
      errorMessage.value = '服务端展示图任务与当前方案不匹配，拒绝使用该结果。'
      return
    }
    taskStatus.value = task.status
    if (task.status === 'succeeded') {
      const current = await getOutfit(outfitId.value!)
      if (!isPollingCurrent(generation, session))
        return
      hasImageRef.value = Boolean(task.result?.image_ref
        && current.outfit.mannequin_image_ref === task.result.image_ref)
      if (hasImageRef.value && current.outfit.mannequin_image_ref)
        await loadPrivatePreview(current.outfit.mannequin_image_ref, session)
      else
        errorMessage.value = '任务结果与当前方案展示图引用不一致，已拒绝展示该旧图。'
      return
    }
    if (task.status === 'failed') {
      errorMessage.value = task.error_message || `展示图生成失败（${task.error_code || '未知错误'}）。`
      return
    }
    errorMessage.value = ''
    pollTimer = setTimeout(() => pollTask(generation, session), 2000)
  }
  catch (error) {
    if (!isPollingCurrent(generation, session))
      return
    taskStatus.value = 'failed'
    errorMessage.value = error instanceof Error ? error.message : '展示图任务状态读取失败'
  }
}

function stopPolling() {
  pollingActive = false
  pollingGeneration += 1
  if (pollTimer)
    clearTimeout(pollTimer)
  pollTimer = undefined
}

function leavePage() {
  pageActive = false
  clearLegacyOutfitStorage()
  outfitRequestGeneration += 1
  createGeneration += 1
  stopPolling()
  previewRequest += 1
  outfitTitle.value = ''
  hasImageRef.value = false
  imageDataUrl.value = ''
  previewError.value = ''
  taskId.value = null
  taskStatus.value = ''
  errorMessage.value = ''
  loading.value = false
  creating.value = false
}

function startPolling(session: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>) {
  if (!taskId.value)
    return
  stopPolling()
  pollingActive = true
  pollAttempts = 0
  const generation = ++pollingGeneration
  void pollTask(generation, session)
}

async function activatePage() {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session) {
    errorMessage.value = '请登录并确认当前门店后查看展示图。'
    return
  }
  pageActive = true
  if (await loadOutfit(session) && isSameOutfitSession(session)) {
    restoreTaskId(session)
    startPolling(session)
  }
}

onLoad((query) => {
  outfitId.value = parseId(query?.id)
  clearLegacyOutfitStorage()
})
watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  leavePage()
  errorMessage.value = '员工或门店已切换，旧方案及图片内容已清除，请重新进入。'
}, { flush: 'sync' })

onShow(() => {
  void activatePage()
})
onHide(leavePage)
onUnload(leavePage)

function operationErrorMessage(error: unknown) {
  if (error && typeof error === 'object') {
    const candidate = error as { statusCode?: unknown, code?: unknown, message?: unknown }
    const status = candidate.statusCode === 501 || candidate.statusCode === 503
      ? candidate.statusCode
      : candidate.code === 501 || candidate.code === 503
        ? candidate.code
        : null
    if (status)
      return `图像服务暂不可用（${status}）：${typeof candidate.message === 'string' ? candidate.message : '任务未创建'}。已保存方案保留，可稍后重试。`
    if (typeof candidate.message === 'string')
      return `${candidate.message}。已保存方案保留，可稍后重试。`
  }
  return '展示图任务创建失败。已保存方案保留，可稍后重试。'
}

async function requestRender() {
  if (!requireBusinessAccess() || !pageActive || !outfitId.value || creating.value)
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return
  if (taskStatus.value === 'pending' || taskStatus.value === 'processing')
    return

  const generation = ++createGeneration
  const currentOutfitId = outfitId.value
  creating.value = true
  errorMessage.value = ''
  try {
    const task = await createMannequinRender(currentOutfitId)
    if (!Number.isSafeInteger(task.task_id) || task.task_id < 1 || task.is_simulated !== false)
      throw new Error('服务端未返回有效的真实展示图任务。')

    const record = createMannequinTaskRecoveryRecord(session, currentOutfitId, task.task_id)
    uni.setStorageSync(getMannequinTaskStorageKey(session, currentOutfitId), record)
    if (!pageActive || generation !== createGeneration || !isSameOutfitSession(session))
      return

    taskId.value = task.task_id
    taskStatus.value = task.status
    startPolling(session)
  }
  catch (error) {
    if (!pageActive || generation !== createGeneration || !isSameOutfitSession(session))
      return
    errorMessage.value = operationErrorMessage(error)
    taskStatus.value = ''
  }
  finally {
    if (generation === createGeneration)
      creating.value = false
  }
}
</script>

<template>
  <view class="render-page">
    <text class="eyebrow">MANNEQUIN PREVIEW</text>
    <text class="title">假人展示图</text>
    <text class="description">{{ outfitTitle ? `${outfitTitle} · ` : '' }}依据已确认并保存的真实衣物方案生成。不使用顾客本人照片，也不代表真人上身效果；供应商保真度仍待验证。</text>
    <view v-if="imageDataUrl" class="visual">
      <image class="preview-image" :src="imageDataUrl" mode="aspectFit" />
    </view>
    <view v-else class="visual">
      <text>{{ loading ? '正在读取方案…' : hasImageRef ? previewError || '展示图已生成' : '展示图待生成' }}</text>
    </view>
    <view class="status-card">
      <text class="status-title">{{ taskId ? `任务 #${taskId} · ${taskStatus || '读取中'}` : '尚未创建图像任务' }}</text>
      <text class="status-note">{{ errorMessage || '图片仅作为视觉预览，不代表准确的实物搭配效果。供应商保真度仍待验证，请勿作为准确交付。' }}</text>
      <wd-button v-if="hasImageRef && !imageDataUrl" class="preview-retry" size="small" variant="plain" @click="loadOutfit">
        重新读取授权图片
      </wd-button>
    </view>
    <wd-button class="render-button" type="primary" size="large" round :loading="creating" :disabled="creating || loading || taskStatus === 'pending' || taskStatus === 'processing' || !outfitId || !outfitTitle" @click="requestRender">
      {{ creating ? '正在创建任务…' : taskStatus === 'failed' ? '重试展示图任务 ↗' : hasImageRef ? '重新生成展示图 ↗' : '生成展示图 ↗' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.render-page {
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
.visual {
  display: flex;
  height: 420rpx;
  margin-top: 30rpx;
  align-items: center;
  justify-content: center;
  border-radius: 18rpx;
  color: #657565;
  background: linear-gradient(145deg, #dfe6dc, #b4c0b1);
  font-size: 27rpx;
}
.preview-image {
  width: 100%;
  height: 100%;
}
.status-card {
  margin-top: 28rpx;
  padding: 28rpx 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.status-title {
  display: block;
  font-size: 29rpx;
  font-weight: 600;
}
.status-note {
  display: block;
  margin-top: 14rpx;
  color: #818a81;
  font-size: 25rpx;
  line-height: 1.6;
}
.preview-retry {
  margin-top: 16rpx;
}
.render-button {
  position: fixed;
  right: 32rpx;
  bottom: calc(24px + env(safe-area-inset-bottom));
  left: 32rpx;
  width: auto;
  margin: 0;
  --wot-button-primary-bg: #435b49;
}
</style>
