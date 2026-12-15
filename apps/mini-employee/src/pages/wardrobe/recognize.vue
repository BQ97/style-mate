<script setup lang="ts">
import type { RecognitionRecoveryRecord, RecognitionSessionScope, RecognitionTask, WardrobeItemInput } from '@/api/wardrobe'
import {
  clearRecognitionImagesExcept,
  createRecognitionRecoveryRecord,
  createRecognitionTask,
  createWardrobeItem,
  forgetRecognitionImage,
  getRecognitionTask,
  getRememberedRecognitionImage,
  isRecognitionRecoveryRecord,
  matchesRecognitionRecoveryScope,
  rememberRecognitionImage,
} from '@/api/wardrobe'
import { garmentGenderLabels, topRoleLabels } from './garment-labels'
import { fetchPrivateImage, uploadPrivateImage } from '@/api/images'
import { getErrorMessage } from '@/http/tools/enum'
import { requireBusinessAccess } from '@/router/access'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'

definePage({ style: { navigationBarTitleText: '单件衣物识别' } })

const taskStorageKey = 'employeeWardrobeRecognitionTask'
const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const localImage = ref('')
const imageRef = ref('')
const taskId = ref<number | null>(null)
const status = ref<'idle' | 'uploading' | 'pending' | 'processing' | 'succeeded' | 'failed' | 'timeout' | 'error'>('idle')
const taskError = ref('')
const candidate = ref<RecognitionTask['result']>(null)
const confidence = ref<Record<string, number>>({})
const needsReview = ref(false)
const submitting = ref(false)
const pollCount = ref(0)
const firstShow = ref(true)
let pageVisible = true
let activeScope: RecognitionSessionScope | null = null
const confidenceLabels: Record<string, string> = {
  category: '一级分类',
  subcategory: '二级分类',
  color: '主色',
  secondary_color: '辅色',
  pattern: '图案',
  gender: '适用性别',
  top_role: '上身角色',
  seasons: '季节',
  occasions: '场合',
}
const confidenceEntries = computed(() => Object.entries(confidence.value)
  .filter(([key, value]) => confidenceLabels[key] && Number.isFinite(value))
  .map(([key, value]) => ({ label: confidenceLabels[key], value: Math.round(value * 100) })))
let pollTimer: ReturnType<typeof setTimeout> | null = null

const reviewFields = reactive({
  category: '',
  subcategory: '',
  color: '',
  secondaryColor: '',
  pattern: '',
  gender: '' as '' | keyof typeof garmentGenderLabels,
  topRole: '' as '' | keyof typeof topRoleLabels,
  seasons: '',
  occasions: '',
  brand: '',
  size: '',
})

const canConfirm = computed(() => status.value === 'succeeded' && Boolean(taskId.value && imageRef.value) && !submitting.value)
const statusText = computed(() => ({
  idle: '',
  uploading: '正在上传图片并创建识别任务…',
  pending: '识别任务排队中…',
  processing: '正在识别衣物属性…',
  succeeded: '识别完成，请人工检查并修改候选信息。',
  failed: taskError.value || '识别失败，可重试或改为手动录入。',
  timeout: '等待识别超时。任务仍可恢复，请稍后重新进入查看。',
  error: taskError.value || '暂时无法读取任务，请检查网络后重试。',
}[status.value]))

function currentRecognitionScope(): RecognitionSessionScope | null {
  const employeeId = userStore.userInfo.userId
  const branchId = branchStore.currentBranch?.id
  if (!tokenStore.updateNowTime().hasLogin || !Number.isSafeInteger(employeeId) || employeeId <= 0 || !branchId)
    return null
  return { employeeId, branchId }
}

function sameScope(left: RecognitionSessionScope | null, right: RecognitionSessionScope | null) {
  return Boolean(left && right && left.employeeId === right.employeeId && left.branchId === right.branchId)
}

function resetPageRecognitionState() {
  clearPollTimer()
  taskId.value = null
  imageRef.value = ''
  localImage.value = ''
  candidate.value = null
  confidence.value = {}
  needsReview.value = false
  taskError.value = ''
  status.value = 'idle'
  pollCount.value = 0
}

function synchronizeSessionScope() {
  const scope = currentRecognitionScope()
  clearRecognitionImagesExcept(scope)
  if (!scope) {
    uni.removeStorageSync(taskStorageKey)
    resetPageRecognitionState()
    activeScope = null
    return null
  }

  if (activeScope && !sameScope(activeScope, scope)) {
    uni.removeStorageSync(taskStorageKey)
    resetPageRecognitionState()
  }
  activeScope = scope

  const stored: unknown = uni.getStorageSync(taskStorageKey)
  if (stored != null && (!isRecognitionRecoveryRecord(stored) || !matchesRecognitionRecoveryScope(stored, scope)))
    uni.removeStorageSync(taskStorageKey)
  return scope
}

function isCurrentScope(scope: RecognitionSessionScope) {
  return sameScope(scope, currentRecognitionScope())
}

function saveRecoverableTask() {
  const scope = currentRecognitionScope()
  if (!taskId.value || !scope || !sameScope(activeScope, scope)) {
    uni.removeStorageSync(taskStorageKey)
    return
  }
  const record = createRecognitionRecoveryRecord(taskId.value, scope)
  if (record)
    uni.setStorageSync(taskStorageKey, record)
}

function clearPollTimer() {
  if (pollTimer) {
    clearTimeout(pollTimer)
    pollTimer = null
  }
}

function clearRecoverableTask() {
  if (taskId.value && activeScope)
    forgetRecognitionImage(taskId.value, activeScope)
  taskId.value = null
  uni.removeStorageSync(taskStorageKey)
}

function applyTask(task: RecognitionTask) {
  if (task.status === 'failed') {
    status.value = 'failed'
    taskError.value = task.error_message || '识别失败，可重试或改为手动录入。'
    candidate.value = null
    clearPollTimer()
    return
  }
  if (task.status === 'succeeded' && task.result) {
    candidate.value = task.result
    const attributes = task.result.attributes
    reviewFields.category = attributes.category || ''
    reviewFields.subcategory = attributes.subcategory || ''
    reviewFields.color = attributes.color || ''
    reviewFields.secondaryColor = attributes.secondary_color || ''
    reviewFields.pattern = attributes.pattern || ''
    reviewFields.gender = attributes.gender || ''
    reviewFields.topRole = attributes.top_role || ''
    reviewFields.seasons = attributes.seasons.join(', ')
    reviewFields.occasions = attributes.occasions.join(', ')
    reviewFields.brand = attributes.brand || ''
    reviewFields.size = attributes.size || ''
    confidence.value = task.result.confidence
    needsReview.value = task.result.needs_review
    status.value = 'succeeded'
    taskError.value = imageRef.value ? '' : '已恢复任务结果，但为保护私有图片引用，本次会话无法恢复原图；请重新识别或手动录入。'
    clearPollTimer()
    return
  }
  status.value = task.status
}

async function loadTask(id: number, ref: string | undefined, scope: RecognitionSessionScope) {
  if (!isCurrentScope(scope)) {
    synchronizeSessionScope()
    return
  }
  taskId.value = id
  if (ref) {
    imageRef.value = ref
    try {
      localImage.value = await fetchPrivateImage(ref)
    }
    catch {
      localImage.value = ''
    }
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
  }
  try {
    const task = await getRecognitionTask(id)
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    if (task.is_simulated) {
      status.value = 'error'
      taskError.value = '服务端返回了非真实识别任务，此结果不会用于入橱。'
      return
    }
    applyTask(task)
    saveRecoverableTask()
    if (task.status === 'pending' || task.status === 'processing')
      startPolling()
  }
  catch {
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    status.value = 'error'
    taskError.value = '无法恢复识别任务，请确认仍属于当前账号和门店。'
  }
}

function startPolling() {
  if (!pageVisible || !taskId.value || pollTimer || (status.value !== 'pending' && status.value !== 'processing'))
    return
  const scope = activeScope
  const pollingTaskId = taskId.value
  if (!scope || !isCurrentScope(scope)) {
    synchronizeSessionScope()
    return
  }
  pollTimer = setTimeout(async () => {
    pollTimer = null
    if (!pageVisible || !isCurrentScope(scope) || taskId.value !== pollingTaskId) {
      synchronizeSessionScope()
      return
    }
    try {
      const task = await getRecognitionTask(pollingTaskId)
      if (!pageVisible || !isCurrentScope(scope) || taskId.value !== pollingTaskId) {
        synchronizeSessionScope()
        return
      }
      if (task.is_simulated) {
        status.value = 'error'
        taskError.value = '服务端返回了非真实识别任务，此结果不会用于入橱。'
        return
      }
      applyTask(task)
      if (task.status === 'pending' || task.status === 'processing') {
        pollCount.value += 1
        if (pollCount.value >= 20) {
          status.value = 'timeout'
          clearPollTimer()
        }
        else {
          startPolling()
        }
      }
    }
    catch {
      if (!isCurrentScope(scope)) {
        synchronizeSessionScope()
        return
      }
      status.value = 'error'
      taskError.value = '读取识别进度失败；重新进入页面可恢复任务。'
      clearPollTimer()
    }
  }, 3000)
}

function chooseImage() {
  if (!requireBusinessAccess() || submitting.value)
    return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: (result) => {
      clearPollTimer()
      clearRecoverableTask()
      taskId.value = null
      imageRef.value = ''
      candidate.value = null
      status.value = 'idle'
      taskError.value = ''
      pollCount.value = 0
      localImage.value = result.tempFilePaths[0] || ''
    },
  })
}

async function beginRecognition() {
  if (submitting.value || !requireBusinessAccess())
    return
  const scope = synchronizeSessionScope()
  if (!scope) {
    uni.showToast({ title: '无法确认当前员工和门店身份，请重新登录', icon: 'none' })
    return
  }
  if (!localImage.value && !imageRef.value) {
    uni.showToast({ title: '请先拍摄或选择单件衣物图片', icon: 'none' })
    return
  }
  if (taskId.value && activeScope)
    forgetRecognitionImage(taskId.value, activeScope)
  taskId.value = null
  uni.removeStorageSync(taskStorageKey)
  submitting.value = true
  status.value = 'uploading'
  taskError.value = ''
  try {
    if (!imageRef.value) {
      const uploaded = await uploadPrivateImage(localImage.value)
      if (!isCurrentScope(scope)) {
        synchronizeSessionScope()
        return
      }
      imageRef.value = uploaded.url
    }
    const created = await createRecognitionTask(imageRef.value)
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    if (created.is_simulated) {
      status.value = 'error'
      taskError.value = '服务端未创建真实识别任务。'
      return
    }
    taskId.value = created.task_id
    rememberRecognitionImage(created.task_id, imageRef.value, scope)
    saveRecoverableTask()
    status.value = created.status
    candidate.value = null
    pollCount.value = 0
    if (created.status === 'pending' || created.status === 'processing')
      startPolling()
    else
      await loadTask(created.task_id, imageRef.value, scope)
  }
  catch (error) {
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    status.value = 'error'
    taskError.value = getErrorMessage(error, '上传或创建识别任务失败，已保留图片，可重试。')
  }
  finally {
    submitting.value = false
  }
}

async function queryOrRetryRecognition() {
  if (taskId.value && (status.value === 'timeout' || status.value === 'error')) {
    const scope = synchronizeSessionScope()
    if (!scope) {
      status.value = 'error'
      taskError.value = '无法确认当前员工和门店身份，请重新登录。'
      return
    }
    const existingTaskId = taskId.value
    submitting.value = true
    status.value = 'pending'
    taskError.value = ''
    try {
      await loadTask(existingTaskId, getRememberedRecognitionImage(existingTaskId, scope), scope)
    }
    finally {
      submitting.value = false
    }
    return
  }
  await beginRecognition()
}

function splitValues(value: string) {
  return value.split(',').map(part => part.trim()).filter(Boolean)
}

async function confirmCandidate() {
  if (submitting.value || !requireBusinessAccess())
    return
  const scope = synchronizeSessionScope()
  if (!scope) {
    uni.showToast({ title: '无法确认当前员工和门店身份，请重新登录', icon: 'none' })
    return
  }
  if (!taskId.value || !imageRef.value || status.value !== 'succeeded') {
    uni.showToast({ title: '缺少原图或识别任务，不能确认入橱', icon: 'none' })
    return
  }
  if (!reviewFields.category.trim()) {
    uni.showToast({ title: '请填写衣物类别', icon: 'none' })
    return
  }
  if (reviewFields.topRole && reviewFields.category.trim() !== 'tops' && reviewFields.category.trim() !== 'outerwear') {
    uni.showToast({ title: '上身穿着角色仅适用于上衣和外套', icon: 'none' })
    return
  }

  submitting.value = true
  try {
    const payload: WardrobeItemInput = {
      category: reviewFields.category.trim(),
      subcategory: reviewFields.subcategory.trim() || null,
      color: reviewFields.color.trim() || null,
      secondary_color: reviewFields.secondaryColor.trim() || null,
      pattern: reviewFields.pattern.trim() || null,
      gender: reviewFields.gender || null,
      top_role: reviewFields.topRole || null,
      seasons: splitValues(reviewFields.seasons),
      occasions: splitValues(reviewFields.occasions),
      brand: reviewFields.brand.trim() || null,
      size: reviewFields.size.trim() || null,
      notes: null,
      source: 'recognition',
      recognition_task_id: taskId.value,
      image_ref: imageRef.value,
    }
    await createWardrobeItem(payload)
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    clearPollTimer()
    clearRecoverableTask()
    uni.showToast({ title: '衣物已加入门店衣橱', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 300)
  }
  catch {
    if (!isCurrentScope(scope)) {
      synchronizeSessionScope()
      return
    }
    taskError.value = '保存失败，候选信息和原图引用已保留，可重试。'
  }
  finally {
    submitting.value = false
  }
}

function openManualEntry() {
  clearPollTimer()
  const manualUrl = imageRef.value
    ? `/pages/wardrobe/add?imageRef=${encodeURIComponent(imageRef.value)}`
    : '/pages/wardrobe/add'
  uni.navigateTo({ url: manualUrl })
}

onLoad((options) => {
  if (!requireBusinessAccess())
    return
  const scope = synchronizeSessionScope()
  if (!scope) {
    status.value = 'error'
    taskError.value = '无法确认当前员工和门店身份，请重新登录。'
    return
  }
  const routeId = Number(options?.taskId)
  const savedValue: unknown = uni.getStorageSync(taskStorageKey)
  const saved = isRecognitionRecoveryRecord(savedValue) && matchesRecognitionRecoveryScope(savedValue, scope)
    ? savedValue as RecognitionRecoveryRecord
    : null
  const recoverId = Number.isSafeInteger(routeId) && routeId > 0
    ? routeId
    : saved?.taskId || 0
  if (recoverId) {
    const recoveredRef = getRememberedRecognitionImage(recoverId, scope)
    void loadTask(recoverId, recoveredRef, scope)
  }
})

onShow(() => {
  const scope = synchronizeSessionScope()
  pageVisible = true
  if (!scope)
    return
  if (firstShow.value) {
    firstShow.value = false
    return
  }
  if (taskId.value && (status.value === 'pending' || status.value === 'processing' || status.value === 'timeout' || status.value === 'error')) {
    pollCount.value = 0
    status.value = 'pending'
    startPolling()
  }
})

onHide(() => {
  pageVisible = false
  clearPollTimer()
  const scope = currentRecognitionScope()
  if (!scope || !sameScope(activeScope, scope)) {
    clearRecognitionImagesExcept(scope)
    uni.removeStorageSync(taskStorageKey)
    resetPageRecognitionState()
    activeScope = scope
  }
})
onUnload(() => {
  pageVisible = false
  clearPollTimer()
})
</script>

<template>
  <view class="recognize-page">
    <text class="page-title">单件衣物识别</text>
    <text class="intro">一次只拍一件衣物。识别结果仅作建议，确认前不会加入门店衣橱。</text>

    <view class="image-card" @click="chooseImage">
      <image v-if="localImage" :src="localImage" class="selected-image" mode="aspectFit" />
      <view v-else class="image-placeholder">
        <text class="plus">＋</text>
        <text>拍摄或选择一件衣物</text>
      </view>
      <text class="image-caption">{{ imageRef ? '私有原图已上传' : '图片只用于本次识别与衣橱记录' }}</text>
    </view>

    <view v-if="statusText" class="task-status" :class="`status-${status}`">
      <text>{{ statusText }}</text>
      <text v-if="taskId" class="task-id">任务编号：{{ taskId }}</text>
    </view>

    <view v-if="status === 'failed' || status === 'timeout' || status === 'error'" class="task-actions">
      <wd-button v-if="status === 'failed' || status === 'timeout' || status === 'error'" block type="primary" :disabled="submitting || (!taskId && !localImage && !imageRef)" @click="queryOrRetryRecognition">
        {{ status === 'failed' ? '重试识别' : '重新查询 / 重试识别' }}
      </wd-button>
      <wd-button block variant="plain" @click="openManualEntry">
        改为手动录入
      </wd-button>
    </view>
    <wd-button
      v-else-if="status === 'idle'"
      class="start-button"
      block
      type="primary"
      :loading="submitting"
      :disabled="submitting || !localImage"
      @click="beginRecognition"
    >
      开始识别
    </wd-button>
    <view v-else-if="status === 'uploading' || status === 'pending' || status === 'processing'" class="progress-note">
      离开此页会暂停轮询，重新进入后可恢复任务状态。
    </view>

    <view v-if="candidate" class="candidate-card">
      <view class="candidate-heading">
        <text class="candidate-title">检查识别建议</text>
        <text v-if="needsReview" class="review-tag">建议复核</text>
      </view>
      <text class="confidence-note">字段置信度（模型未提供的品牌、尺码、价格保持空值）</text>
      <view v-if="confidenceEntries.length" class="confidence-list">
        <text v-for="entry in confidenceEntries" :key="entry.label" class="confidence-pill">{{ entry.label }} {{ entry.value }}%</text>
      </view>
      <view class="candidate-fields">
        <wd-input v-model="reviewFields.category" label="一级分类" placeholder="请确认类别" />
        <wd-input v-model="reviewFields.subcategory" label="二级分类" placeholder="可选" />
        <wd-input v-model="reviewFields.color" label="主色" placeholder="可选" />
        <wd-input v-model="reviewFields.secondaryColor" label="辅色" placeholder="可选" />
        <wd-input v-model="reviewFields.pattern" label="图案" placeholder="可选" />
        <view class="choice-row">
          <text class="choice-label">适用性别</text>
          <text :class="{ selected: reviewFields.gender === '' }" @click="reviewFields.gender = ''">未设置</text>
          <text v-for="(label, value) in garmentGenderLabels" :key="value" :class="{ selected: reviewFields.gender === value }" @click="reviewFields.gender = value">{{ label }}</text>
        </view>
        <view v-if="['tops', 'outerwear'].includes(reviewFields.category.trim())" class="choice-row">
          <text class="choice-label">上身角色</text>
          <text :class="{ selected: reviewFields.topRole === '' }" @click="reviewFields.topRole = ''">未设置</text>
          <text v-for="(label, value) in topRoleLabels" :key="value" :class="{ selected: reviewFields.topRole === value }" @click="reviewFields.topRole = value">{{ label }}</text>
        </view>
        <wd-input v-model="reviewFields.seasons" label="建议季节" placeholder="多个用逗号分隔" />
        <wd-input v-model="reviewFields.occasions" label="建议场合" placeholder="多个用逗号分隔" />
        <wd-input v-model="reviewFields.brand" label="品牌" placeholder="未知时保持空白" />
        <wd-input v-model="reviewFields.size" label="尺码" placeholder="未知时保持空白" />
      </view>
      <view v-if="candidate && !imageRef" class="blocked-note">
        {{ taskError || '无法恢复原图引用，因此不能将此任务确认入橱。' }}
      </view>
      <view class="candidate-actions">
        <wd-button block type="primary" :loading="submitting" :disabled="!canConfirm" @click="confirmCandidate">
          确认并加入衣橱
        </wd-button>
        <wd-button block variant="plain" :disabled="submitting" @click="openManualEntry">
          放弃识别，手动录入
        </wd-button>
      </view>
    </view>
  </view>
</template>

<style scoped lang="scss">
.recognize-page {
  min-height: 100vh;
  padding: 38rpx 32rpx 160rpx;
  box-sizing: border-box;
  color: #253128;
  background: #f5f6f3;
}
.page-title {
  display: block;
  font-size: 40rpx;
  font-weight: 650;
}
.intro {
  display: block;
  margin-top: 16rpx;
  color: #657367;
  font-size: 25rpx;
  line-height: 1.65;
}
.image-card {
  position: relative;
  display: flex;
  height: 440rpx;
  margin-top: 30rpx;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 20rpx;
  background: #fff;
}
.selected-image {
  width: 100%;
  height: 100%;
}
.image-placeholder {
  display: flex;
  flex-direction: column;
  align-items: center;
  color: #657367;
  font-size: 25rpx;
}
.plus {
  margin-bottom: 12rpx;
  color: #536d59;
  font-size: 60rpx;
}
.image-caption {
  position: absolute;
  right: 16rpx;
  bottom: 14rpx;
  left: 16rpx;
  color: #8b948b;
  font-size: 21rpx;
  text-align: center;
}
.start-button,
.task-actions,
.candidate-actions {
  margin-top: 24rpx;
}
.task-actions {
  display: flex;
  flex-direction: column;
  gap: 14rpx;
}
.task-status {
  display: flex;
  flex-direction: column;
  gap: 8rpx;
  margin-top: 22rpx;
  padding: 22rpx;
  border-radius: 14rpx;
  background: #e9eee9;
  color: #526554;
  font-size: 24rpx;
  line-height: 1.5;
}
.status-failed,
.status-error,
.status-timeout {
  color: #8e493f;
  background: #f6e8e5;
}
.task-id,
.confidence-note {
  color: #8b948b;
  font-size: 21rpx;
}
.confidence-list {
  display: flex;
  flex-wrap: wrap;
  gap: 10rpx;
  margin-bottom: 14rpx;
}
.confidence-pill {
  padding: 8rpx 12rpx;
  border-radius: 22rpx;
  color: #536751;
  background: #edf2eb;
  font-size: 20rpx;
}
.progress-note {
  margin-top: 16rpx;
  color: #8b948b;
  font-size: 22rpx;
  text-align: center;
}
.candidate-card {
  margin-top: 30rpx;
  padding: 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.candidate-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.candidate-title {
  font-size: 29rpx;
  font-weight: 650;
}
.review-tag {
  padding: 8rpx 14rpx;
  border-radius: 24rpx;
  color: #90513d;
  background: #faeee8;
  font-size: 21rpx;
}
.confidence-note {
  display: block;
  margin: 14rpx 0;
  line-height: 1.5;
}
.candidate-fields {
  overflow: hidden;
  border-radius: 12rpx;
}
.blocked-note {
  margin-top: 18rpx;
  color: #a64b42;
  font-size: 23rpx;
  line-height: 1.5;
}
.candidate-actions {
  display: flex;
  flex-direction: column;
  gap: 14rpx;
}
.choice-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12rpx;
  padding: 18rpx 0;
  border-top: 1rpx solid #f0f1ec;
}
.choice-row text {
  padding: 10rpx 16rpx;
  border-radius: 28rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 23rpx;
}
.choice-row .selected {
  background: #e2ebe1;
  color: #46624d;
  font-weight: 600;
}
.choice-row .choice-label {
  padding-left: 0;
  background: transparent;
  color: #252b25;
  font-weight: 600;
}
</style>
