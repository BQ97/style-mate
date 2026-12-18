<script setup lang="ts">
import type { Garment, OutfitRecord } from '@/api/outfit'
import type { TryOnTask } from '@/api/try-on'
import type { SubjectPhotoUpload } from '@/api/images'
import { fetchPrivateImage, getSubjectPhoto, retrySubjectPhoto, uploadSubjectPhoto } from '@/api/images'
import { getOutfit, listOutfits, listStoreGarments } from '@/api/outfit'
import { createTryOnTask, deleteTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'
import {
  createTryOnTaskRecoveryRecord,
  getOutfitSessionSnapshot,
  getTryOnTaskStorageKey,
  isSameOutfitSession,
  parseTryOnTaskRecoveryRecord,
} from '@/pages/outfit/session'
import { requireBusinessAccess } from '@/router/access'

definePage({ style: { navigationBarTitleText: '本人照片试穿' } })

const selectionMode = ref<'outfit' | 'garments'>('outfit')
const outfits = ref<OutfitRecord[]>([])
const garments = ref<Garment[]>([])
const selectedOutfit = ref<OutfitRecord | null>(null)
const selectedGarments = ref<Garment[]>([])
const imagePreview = ref('')
const personPhoto = ref('')
const subjectId = ref<number | null>(null)
const subjectTaskId = ref<number | null>(null)
const subjectStatus = ref<'pending' | 'processing' | 'succeeded' | 'failed' | null>(null)
const subjectAppearanceGender = ref<'male' | 'female' | 'unknown' | null>(null)
const subjectUsed = ref(false)
const subjectError = ref('')
const subjectUploading = ref(false)
const subjectRetrying = ref(false)
const resultImage = ref('')
const resultImageError = ref('')
const submitError = ref('')
const submitting = ref(false)
const selectionError = ref('')
const selectionLoading = ref(false)
const selectionPage = ref(1)
const selectionLastPage = ref(1)
const history = ref<TryOnTask[]>([])
const historyPage = ref(1)
const historyLastPage = ref(1)
const historyError = ref('')
const historyLoading = ref(false)
const task = ref<TryOnTask | null>(null)
const taskError = ref('')
const taskLoading = ref(false)
const deleting = ref(false)
const timedOut = ref(false)
let active = false
let generation = 0
let selectionRequest = 0
let taskRequest = 0
let historyRequest = 0
let previewRequest = 0
let resultRequest = 0
let timer: ReturnType<typeof setTimeout> | undefined
let subjectTimer: ReturnType<typeof setTimeout> | undefined
let attempts = 0
let subjectAttempts = 0
let requestedTaskId: number | null = null

const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})
const subjectBusy = computed(() => subjectUploading.value
  || subjectRetrying.value
  || subjectStatus.value === 'pending'
  || subjectStatus.value === 'processing')
const tryOnSubmitDisabled = computed(() => subjectBusy.value
  || submitting.value
  || subjectStatus.value !== 'succeeded'
  || subjectUsed.value)

function stopPolling() {
  if (timer)
    clearTimeout(timer)
  timer = undefined
  taskRequest++
  taskLoading.value = false
}

function stopSubjectPolling() {
  if (subjectTimer)
    clearTimeout(subjectTimer)
  subjectTimer = undefined
}

function clearState() {
  generation++
  selectionRequest++
  historyRequest++
  previewRequest++
  resultRequest++
  stopPolling()
  stopSubjectPolling()
  outfits.value = []
  garments.value = []
  selectedOutfit.value = null
  selectedGarments.value = []
  imagePreview.value = ''
  personPhoto.value = ''
  subjectId.value = null
  subjectTaskId.value = null
  subjectStatus.value = null
  subjectAppearanceGender.value = null
  subjectUsed.value = false
  subjectError.value = ''
  subjectUploading.value = false
  subjectRetrying.value = false
  resultImage.value = ''
  resultImageError.value = ''
  submitError.value = ''
  submitting.value = false
  selectionError.value = ''
  selectionLoading.value = false
  history.value = []
  selectionPage.value = 1
  selectionLastPage.value = 1
  historyPage.value = 1
  historyLastPage.value = 1
  historyError.value = ''
  historyLoading.value = false
  task.value = null
  taskError.value = ''
  timedOut.value = false
  deleting.value = false
}

watch(sessionKey, () => {
  clearState()
  requestedTaskId = null
})

function current(scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  return active && epoch === generation && isSameOutfitSession(scope)
}

function applySubjectResult(result: SubjectPhotoUpload) {
  subjectId.value = result.subject_id
  subjectTaskId.value = result.subject_analysis_task_id
  subjectStatus.value = result.status
  subjectAppearanceGender.value = result.appearance_gender
  subjectUsed.value = false
}

function startSubjectPolling(scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  stopSubjectPolling()
  subjectAttempts = 0
  const id = subjectId.value
  if (!id)
    return
  subjectTimer = setTimeout(() => void pollSubjectAnalysis(id, scope, epoch), 3000)
}

async function createTryOnForSubject(id: number, scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  if (!current(scope, epoch) || subjectUsed.value || submitting.value)
    return
  const outfit = selectionMode.value === 'outfit' ? selectedOutfit.value : null
  const garmentIds = selectionMode.value === 'garments' ? selectedGarments.value.map(item => item.id) : []
  if ((!outfit && garmentIds.length === 0)) {
    submitError.value = '请选择试穿对象。'
    return
  }
  submitting.value = true
  subjectUsed.value = true
  submitError.value = ''
  try {
    const taskId = outfit
      ? await createTryOnTask({ subject_id: id, outfit_id: outfit.id })
      : await createTryOnTask({ subject_id: id, garment_ids: garmentIds })
    if (!current(scope, epoch))
      return
    personPhoto.value = ''
    openTask(taskId)
    void loadHistory()
  }
  catch (error) {
    if (current(scope, epoch))
      submitError.value = errorMessage(error, '试穿任务创建失败，请重新选择照片重试。')
  }
  finally {
    if (current(scope, epoch))
      submitting.value = false
  }
}

async function pollSubjectAnalysis(id: number, scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  if (!current(scope, epoch) || subjectId.value !== id)
    return
  if (++subjectAttempts > 120) {
    subjectStatus.value = 'failed'
    subjectError.value = '主体分析等待超时，请重试。'
    return
  }
  try {
    const result = await getSubjectPhoto(id)
    if (!current(scope, epoch) || subjectId.value !== id)
      return
    applySubjectResult(result)
    if (result.status === 'pending' || result.status === 'processing') {
      subjectTimer = setTimeout(() => void pollSubjectAnalysis(id, scope, epoch), 3000)
      return
    }
    if (result.status === 'succeeded')
      await createTryOnForSubject(id, scope, epoch)
    else
      subjectError.value = result.error_message || '人物主体分析失败，请重试。'
  }
  catch (error) {
    if (current(scope, epoch) && subjectId.value === id) {
      subjectStatus.value = 'failed'
      subjectError.value = errorMessage(error, '主体分析查询失败，请重试。')
    }
  }
}

async function loadSelection(page = 1) {
  if (!requireBusinessAccess())
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope) {
    selectionError.value = '无法确认当前员工和门店，请重新登录。'
    return
  }
  const epoch = generation
  const request = ++selectionRequest
  const mode = selectionMode.value
  selectionLoading.value = true
  selectionError.value = ''
  try {
    if (mode === 'outfit') {
      const result = await listOutfits({ current_page: page, per_page: 20 })
      if (!current(scope, epoch) || request !== selectionRequest)
        return
      outfits.value = result.data.filter(item => item.status === 'saved' && item.store_id === scope.storeId)
      selectionPage.value = result.current_page
      selectionLastPage.value = result.last_page
    }
    else {
      const result = await listStoreGarments({ current_page: page, per_page: 20 })
      if (!current(scope, epoch) || request !== selectionRequest)
        return
      garments.value = result.data.filter(item => item.store_id === scope.storeId)
      selectionPage.value = result.current_page
      selectionLastPage.value = result.last_page
    }
  }
  catch (error) {
    if (current(scope, epoch) && request === selectionRequest)
      selectionError.value = errorMessage(error, '选品加载失败，请重试。')
  }
  finally {
    if (current(scope, epoch) && request === selectionRequest)
      selectionLoading.value = false
  }
}

function errorMessage(error: unknown, fallback: string) {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string')
    return error.message
  return fallback
}

function changeMode(mode: 'outfit' | 'garments') {
  if (submitting.value)
    return
  selectionMode.value = mode
  selectedOutfit.value = null
  selectedGarments.value = []
  imagePreview.value = ''
  previewRequest++
  void loadSelection()
}

async function selectOutfit(item: OutfitRecord) {
  if (submitting.value)
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active)
    return
  const epoch = generation
  const request = ++selectionRequest
  selectionLoading.value = true
  selectedOutfit.value = null
  selectionError.value = ''
  try {
    const detail = await getOutfit(item.id)
    if (!current(scope, epoch) || request !== selectionRequest)
      return
    const ids = detail.items.map(entry => entry.garment_id)
    if (detail.outfit.id !== item.id || detail.outfit.store_id !== scope.storeId || detail.outfit.status !== 'saved'
      || ids.length < 1 || ids.length > 4 || ids.some(id => !Number.isSafeInteger(id) || id < 1) || new Set(ids).size !== ids.length
      || detail.items.some(entry => !entry.item_snapshot?.image_ref)) {
      selectionError.value = '方案须已保存且包含 1–4 件不同、带原图的衣物。'
      return
    }
    selectedOutfit.value = detail.outfit
  }
  catch (error) {
    if (current(scope, epoch) && request === selectionRequest)
      selectionError.value = errorMessage(error, '方案读取失败，请重试。')
  }
  finally {
    if (current(scope, epoch) && request === selectionRequest)
      selectionLoading.value = false
  }
}

async function toggleGarment(item: Garment) {
  if (submitting.value)
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active || item.store_id !== scope.storeId)
    return
  selectionError.value = ''
  if (selectedGarments.value.some(entry => entry.id === item.id)) {
    selectedGarments.value = selectedGarments.value.filter(entry => entry.id !== item.id)
    imagePreview.value = ''
    previewRequest++
    return
  }
  if (!item.image_ref || selectedGarments.value.length >= 4) {
    selectionError.value = item.image_ref ? '一次最多选择 4 件衣物。' : '此衣物没有原图，请先补图。'
    return
  }
  selectedGarments.value = [...selectedGarments.value, item]
  const epoch = generation
  const request = ++previewRequest
  imagePreview.value = ''
  try {
    const preview = await fetchPrivateImage(item.image_ref)
    if (current(scope, epoch) && request === previewRequest)
      imagePreview.value = preview
  }
  catch (error) {
    if (current(scope, epoch) && request === previewRequest)
      selectionError.value = errorMessage(error, '衣物图片读取失败。')
  }
}

function choosePersonPhoto() {
  if (submitting.value || subjectUploading.value || subjectRetrying.value || !requireBusinessAccess())
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active)
    return
  const epoch = generation
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: (result) => {
      if (current(scope, epoch)) {
        personPhoto.value = result.tempFilePaths[0] || ''
        subjectId.value = null
        subjectTaskId.value = null
        subjectStatus.value = null
        subjectAppearanceGender.value = null
        subjectUsed.value = false
        subjectError.value = ''
        submitError.value = ''
        void uploadAndSubmitSubject(result.tempFilePaths[0] || '', scope, epoch)
      }
    },
    fail: (error) => {
      if (current(scope, epoch) && !error.errMsg.includes('cancel'))
        submitError.value = '选择照片失败，请重试。'
    },
  })
}

async function uploadAndSubmitSubject(photo: string, scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  if (!photo || !current(scope, epoch))
    return
  subjectUploading.value = true
  subjectError.value = ''
  try {
    const uploaded = await uploadSubjectPhoto(photo)
    if (!current(scope, epoch))
      return
    applySubjectResult(uploaded)
    if (uploaded.status === 'succeeded') {
      await createTryOnForSubject(uploaded.subject_id, scope, epoch)
      return
    }
    if (uploaded.status === 'pending' || uploaded.status === 'processing') {
      startSubjectPolling(scope, epoch)
      return
    }
    subjectError.value = uploaded.error_message || '人物主体分析失败，请重试。'
  }
  catch (error) {
    if (current(scope, epoch))
      subjectError.value = errorMessage(error, '人物照片上传失败，请重试。')
  }
  finally {
    if (current(scope, epoch))
      subjectUploading.value = false
  }
}

async function retrySubjectAnalysis() {
  if (!subjectId.value || subjectRetrying.value || submitting.value)
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active)
    return
  const epoch = generation
  subjectRetrying.value = true
  subjectError.value = ''
  try {
    const result = await retrySubjectPhoto(subjectId.value)
    if (!current(scope, epoch))
      return
    applySubjectResult(result)
    if (result.status === 'succeeded')
      await createTryOnForSubject(result.subject_id, scope, epoch)
    else if (result.status === 'pending' || result.status === 'processing')
      startSubjectPolling(scope, epoch)
    else
      subjectError.value = result.error_message || '人物主体分析仍未完成，请稍后重试。'
  }
  catch (error) {
    if (current(scope, epoch))
      subjectError.value = errorMessage(error, '主体分析重试失败，请重试。')
  }
  finally {
    if (current(scope, epoch))
      subjectRetrying.value = false
  }
}

async function submitTryOn() {
  if (tryOnSubmitDisabled.value || !requireBusinessAccess())
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active || !subjectId.value)
    return
  await createTryOnForSubject(subjectId.value, scope, generation)
}

async function loadResultImage(ref: string, scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, epoch: number) {
  const request = ++resultRequest
  resultImage.value = ''
  resultImageError.value = ''
  try {
    const image = await fetchPrivateImage(ref)
    if (current(scope, epoch) && request === resultRequest)
      resultImage.value = image
  }
  catch (error) {
    if (current(scope, epoch) && request === resultRequest)
      resultImageError.value = errorMessage(error, '试穿结果图片读取失败。')
  }
}

async function loadHistory(page = 1) {
  if (!requireBusinessAccess())
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope) {
    historyError.value = '无法确认当前员工和门店，请重新登录。'
    return
  }
  const epoch = generation
  const request = ++historyRequest
  historyLoading.value = true
  historyError.value = ''
  try {
    const result = await listTryOnTasks(page)
    if (!current(scope, epoch) || request !== historyRequest)
      return
    history.value = result.data
    historyPage.value = result.current_page
    historyLastPage.value = result.last_page
  }
  catch (error) {
    if (current(scope, epoch) && request === historyRequest) {
      history.value = []
      historyError.value = errorMessage(error, '历史读取失败，请重试。')
    }
  }
  finally {
    if (current(scope, epoch) && request === historyRequest)
      historyLoading.value = false
  }
}

async function pollTask(id: number, request: number, epoch: number, scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>) {
  if (!current(scope, epoch) || request !== taskRequest)
    return
  if (++attempts > 120) {
    timedOut.value = true
    taskError.value = '查询等待超时；任务可能仍在运行，可重新查询。'
    return
  }
  taskLoading.value = true
  try {
    const result = await getTryOnTask(id)
    if (!current(scope, epoch) || request !== taskRequest)
      return
    task.value = result
    history.value = history.value.map(entry => entry.task_id === result.task_id ? result : entry)
    taskError.value = ''
    if (result.status === 'pending' || result.status === 'processing')
      timer = setTimeout(() => void pollTask(id, request, epoch, scope), 2000)
    else if (result.result)
      void loadResultImage(result.result.image_ref, scope, epoch)
  }
  catch (error) {
    if (current(scope, epoch) && request === taskRequest)
      taskError.value = errorMessage(error, '任务状态读取失败，请重试。')
  }
  finally {
    if (current(scope, epoch) && request === taskRequest)
      taskLoading.value = false
  }
}

function openTask(id: number) {
  if (!requireBusinessAccess())
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active)
    return
  uni.setStorageSync(getTryOnTaskStorageKey(scope), createTryOnTaskRecoveryRecord(scope, id))
  stopPolling()
  resultRequest++
  resultImage.value = ''
  resultImageError.value = ''
  task.value = null
  taskError.value = ''
  resultRequest++
  resultImage.value = ''
  resultImageError.value = ''
  timedOut.value = false
  attempts = 0
  requestedTaskId = id
  void pollTask(id, taskRequest, generation, scope)
}

function confirmDelete(id: number) {
  const scope = getOutfitSessionSnapshot()
  if (!scope || !active || deleting.value)
    return
  const epoch = generation
  uni.showModal({
    title: '删除试穿任务',
    content: '确认删除该任务及其结果？此操作不可撤销。',
    success: async (result) => {
      if (!result.confirm || !current(scope, epoch) || deleting.value || !requireBusinessAccess())
        return
      deleting.value = true
      try {
        await deleteTryOnTask(id)
        if (!current(scope, epoch))
          return
        const recoveryKey = getTryOnTaskStorageKey(scope)
        const recoveryTaskId = parseTryOnTaskRecoveryRecord(uni.getStorageSync(recoveryKey), scope)
        if (recoveryTaskId === id)
          uni.removeStorageSync(recoveryKey)
        if (requestedTaskId === id) {
          stopPolling()
          requestedTaskId = null
          task.value = null
          taskError.value = ''
        }
        await loadHistory(historyPage.value)
      }
      catch (error) {
        if (current(scope, epoch))
          historyError.value = errorMessage(error, '删除失败，请重试。')
      }
      finally {
        if (current(scope, epoch))
          deleting.value = false
      }
    },
  })
}

function statusText(status: TryOnTask['status']) {
  return { pending: '排队中', processing: '处理中', succeeded: '已完成', failed: '失败' }[status]
}

onLoad((query) => {
  const id = Number(query?.taskId)
  requestedTaskId = Number.isSafeInteger(id) && id > 0 ? id : null
})
onShow(() => {
  active = true
  void loadSelection()
  void loadHistory()
  if (!requestedTaskId) {
    const scope = getOutfitSessionSnapshot()
    if (scope) {
      const key = getTryOnTaskStorageKey(scope)
      const value: unknown = uni.getStorageSync(key)
      requestedTaskId = parseTryOnTaskRecoveryRecord(value, scope)
      if (value !== undefined && value !== null && requestedTaskId === null)
        uni.removeStorageSync(key)
    }
  }
  if (requestedTaskId)
    openTask(requestedTaskId)
})
onHide(() => {
  active = false
  clearState()
})
onUnload(() => {
  active = false
  clearState()
})
</script>

<template>
  <view class="try-on-page">
    <text class="eyebrow">VIRTUAL TRY-ON</text>
    <text class="title">本人照片试穿</text>
    <text class="description">选择已保存方案，或 1–4 件本店衣物。顾客须主动提供并授权使用本人照片。</text>

    <view class="card">
      <text class="card-title">选择试穿对象</text>
      <view class="mode-row">
        <text :class="{ active: selectionMode === 'outfit' }" @click="changeMode('outfit')">已保存方案</text>
        <text :class="{ active: selectionMode === 'garments' }" @click="changeMode('garments')">1–4 件衣物</text>
      </view>
      <text class="card-note">方案与衣物列表二选一；须有可用原图。</text>
      <text v-if="selectionLoading" class="card-note">正在读取…</text>
      <text v-if="selectionError" class="privacy-note">{{ selectionError }}</text>
      <template v-if="selectionMode === 'outfit'">
        <text v-for="item in outfits" :key="item.id" class="item" @click="selectOutfit(item)">{{ selectedOutfit?.id === item.id ? '✓ ' : '' }}{{ item.title || `方案 #${item.id}` }} (#{{ item.id }})</text>
        <text v-if="!selectionLoading && !outfits.length" class="card-note">本页没有已保存方案。</text>
      </template>
      <template v-else>
        <text v-for="item in garments" :key="item.id" class="item" @click="toggleGarment(item)">{{ selectedGarments.some(entry => entry.id === item.id) ? '✓ ' : '' }}{{ item.category_label || item.category || '衣物' }} · {{ item.color_label || item.color || '颜色未填写' }} (#{{ item.id }}){{ item.image_ref ? '' : ' · 缺少原图' }}</text>
        <text v-if="!selectionLoading && !garments.length" class="card-note">本页没有衣物。</text>
        <text class="card-note">已选 {{ selectedGarments.length }} / 4 件</text>
        <image v-if="imagePreview" class="preview" :src="imagePreview" mode="aspectFit" />
      </template>
      <view class="mode-row">
        <wd-button size="small" variant="plain" :disabled="selectionLoading || selectionPage <= 1" @click="loadSelection(selectionPage - 1)">
          上一页
        </wd-button>
        <text>{{ selectionPage }} / {{ selectionLastPage }}</text>
        <wd-button size="small" variant="plain" :disabled="selectionLoading || selectionPage >= selectionLastPage" @click="loadSelection(selectionPage + 1)">
          下一页
        </wd-button>
        <wd-button size="small" variant="plain" @click="loadSelection(selectionPage)">
          重新加载
        </wd-button>
      </view>
    </view>

    <view class="card">
      <text class="card-title">本人照片与隐私</text>
      <text class="card-note">仅可在顾客主动提供本人照片并明确授权后使用。生成需将照片发送给图片供应商；任务和结果仅发起员工在当前门店可查看。</text>
      <text class="privacy-note">照片和生成图保存在公开存储，持有图片直链的人无需登录即可访问；删除任务不会自动删除上传原图。</text>
      <text class="card-note">试穿仅供视觉预览，不保证身份、衣物还原、尺码、合身度或面料效果。</text>
      <wd-button class="card-action" variant="plain" :disabled="submitting" @click="choosePersonPhoto">
        {{ personPhoto ? '重新选择本人照片' : '选择本人照片' }}
      </wd-button>
      <image v-if="personPhoto" class="preview" :src="personPhoto" mode="aspectFit" />
      <view v-if="subjectUploading || subjectRetrying || subjectStatus === 'processing' || subjectStatus === 'pending'" class="card-note loading-indicator" role="status">
        <view class="loading-spinner" aria-hidden="true" />
        <text>正在分析您的体型与主体特征</text>
      </view>
      <text v-if="subjectStatus === 'succeeded' && subjectAppearanceGender" class="card-note">照片外观候选：{{ subjectAppearanceGender === 'male' ? '男' : subjectAppearanceGender === 'female' ? '女' : '无法判断' }}</text>
      <text v-if="subjectStatus === 'failed' || subjectError" class="privacy-note">{{ subjectError || '人物主体分析失败，请重试。' }}</text>
      <wd-button v-if="subjectId && subjectStatus !== 'succeeded'" class="card-action" variant="plain" :disabled="subjectRetrying || submitting" @click="retrySubjectAnalysis">
        {{ subjectRetrying ? '正在重试主体分析…' : '重试主体分析' }}
      </wd-button>
      <text v-if="submitError" class="privacy-note">{{ submitError }}</text>
      <text v-if="submitting" class="card-note">正在为您生成专属试穿效果</text>
      <wd-button class="card-action" type="primary" :disabled="tryOnSubmitDisabled" @click="submitTryOn">
        {{ submitting ? '正在创建试穿任务…' : '开始试穿' }}
      </wd-button>
    </view>

    <view class="card">
      <text class="card-title">本人发起的任务</text>
      <text class="card-note">仅显示当前员工在当前门店发起的任务。</text>
      <text v-if="historyLoading" class="card-note">正在读取历史…</text>
      <text v-if="historyError" class="privacy-note">{{ historyError }}</text>
      <text v-if="!historyLoading && !historyError && !history.length" class="card-note">暂无任务。</text>
      <view v-for="entry in history" :key="entry.task_id" class="task-row">
        <text @click="openTask(entry.task_id)">任务 #{{ entry.task_id }} · {{ statusText(entry.status) }}</text>
        <wd-button size="small" variant="plain" :disabled="deleting" @click="confirmDelete(entry.task_id)">
          删除
        </wd-button>
      </view>
      <view class="mode-row">
        <wd-button size="small" variant="plain" :disabled="historyLoading || historyPage <= 1" @click="loadHistory(historyPage - 1)">
          上一页
        </wd-button>
        <text>{{ historyPage }} / {{ historyLastPage }}</text>
        <wd-button size="small" variant="plain" :disabled="historyLoading || historyPage >= historyLastPage" @click="loadHistory(historyPage + 1)">
          下一页
        </wd-button>
        <wd-button size="small" variant="plain" @click="loadHistory(historyPage)">
          刷新
        </wd-button>
      </view>
      <view v-if="task || taskError || taskLoading" class="task-detail">
        <text v-if="taskLoading && !task" class="card-note">正在查询任务…</text>
        <text v-if="task" class="card-note">任务 #{{ task.task_id }}：{{ statusText(task.status) }}</text>
        <text v-if="task?.status === 'failed'" class="privacy-note">{{ task.error_message || `任务失败（${task.error_code || '未知错误'}）` }}。可重新选择照片并创建任务。</text>
        <image v-if="resultImage" class="result-image" :src="resultImage" mode="widthFix" @error="resultImage = ''; resultImageError = '试穿结果图片加载失败。'" />
        <text v-if="resultImageError" class="privacy-note">{{ resultImageError }}</text>
        <wd-button v-if="resultImageError && task?.result" size="small" variant="plain" @click="requestedTaskId && openTask(requestedTaskId)">
          重新读取结果
        </wd-button>
        <text v-if="taskError" class="privacy-note">{{ taskError }}</text>
        <wd-button v-if="taskError || timedOut" size="small" variant="plain" @click="requestedTaskId && openTask(requestedTaskId)">
          重新查询
        </wd-button>
      </view>
    </view>
  </view>
</template>

<style scoped lang="scss">
.try-on-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 80rpx;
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
.card-title {
  display: block;
  font-size: 29rpx;
  font-weight: 600;
}
.mode-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 14rpx;
  margin-top: 24rpx;
}
.mode-row text {
  padding: 12rpx;
  color: #637263;
  font-size: 25rpx;
}
.mode-row .active {
  border-radius: 32rpx;
  background: #e2ebe1;
  font-weight: 600;
}
.item {
  display: block;
  padding: 18rpx 0;
  border-bottom: 1px solid #eee;
  font-size: 25rpx;
}
.preview {
  width: 180rpx;
  height: 180rpx;
}
.result-image {
  display: block;
  width: 100%;
  margin-top: 20rpx;
}
.privacy-note {
  display: block;
  margin-top: 16rpx;
  color: #a36747;
  font-size: 24rpx;
  line-height: 1.5;
}
.card-action {
  margin-top: 20rpx;
}
.loading-indicator {
  display: flex;
  align-items: center;
  gap: 12rpx;
}
.loading-spinner {
  width: 28rpx;
  height: 28rpx;
  flex: 0 0 28rpx;
  border: 3rpx solid #d7dfd6;
  border-top-color: #435b49;
  border-radius: 50%;
  animation: loading-spin 0.8s linear infinite;
}
@keyframes loading-spin {
  to {
    transform: rotate(360deg);
  }
}
.task-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
  padding: 16rpx 0;
  font-size: 25rpx;
}
.task-detail {
  margin-top: 18rpx;
}
</style>
