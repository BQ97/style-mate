<script setup lang="ts">
import type { GarmentTaxonomy, TaxonomySnapshot } from '@/api/taxonomy'
import type { RecognitionSessionScope, RecognitionTask, WardrobeItem, WardrobeItemInput, WardrobeSource } from '@/api/wardrobe'
import { getGarmentTaxonomy } from '@/api/taxonomy'
import {
  clearRecognitionImagesExcept,
  createRecognitionRecoveryRecord,
  createRecognitionTask,
  createWardrobeItem,
  forgetRecognitionImage,
  getRecognitionTask,
  getRememberedRecognitionImage,
  getWardrobeItem,
  hasRequiredGarmentImage,
  isRecognitionRecoveryRecord,
  isSameRecognitionScope,
  matchesRecognitionRecoveryScope,
  rememberRecognitionImage,
  updateWardrobeItem,
} from '@/api/wardrobe'
import { compressImage, fetchPrivateImage, uploadPrivateImage } from '@/api/images'
import { getErrorMessage } from '@/http/tools/enum'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'
import { requireBusinessAccess } from '@/router/access'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { garmentGenderLabels, topRoleLabels } from './garment-labels'

definePage({ style: { navigationBarTitleText: '门店衣物', navigationBarBackgroundColor: '#f1f1f1' } })

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const taskStorageKey = 'employeeWardrobeRecognitionTask'
const taxonomy = ref<GarmentTaxonomy | null>(null)
const taxonomyState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const garmentId = ref<number | null>(null)
const recognitionTaskId = ref<number | null>(null)
const imageRef = ref<string | null>(null)
const compressedImage = ref('')
const pageState = ref<'ready' | 'loading' | 'error'>('ready')
const saving = ref(false)
const saveError = ref('')
const firstShow = ref(true)
const recognitionStatus = ref<'idle' | 'uploading' | 'pending' | 'processing' | 'succeeded' | 'failed' | 'timeout' | 'error'>('idle')
const recognitionTaskError = ref('')
const candidate = ref<RecognitionTask['result']>(null)
const confidence = ref<Record<string, number>>({})
const needsReview = ref(false)
const pollCount = ref(0)
let pageVisible = true
let pollTimer: ReturnType<typeof setTimeout> | null = null
let pageScope: RecognitionSessionScope | null = null
const form = reactive({
  categoryId: null as number | null,
  categoryCode: '',
  subcategoryId: null as number | null,
  colorId: null as number | null,
  secondaryColorId: null as number | null,
  patternId: null as number | null,
  gender: '' as '' | keyof typeof garmentGenderLabels,
  topRole: '' as '' | keyof typeof topRoleLabels,
  seasonIds: [] as number[],
  occasionIds: [] as number[],
  source: 'manual' as WardrobeSource,
  price: '',
  saleStatus: 'unknown',
  notes: '',
  localImage: '',
})
const saleStatusOptions = [
  { label: '可售', value: 'available' },
  { label: '不可售', value: 'unavailable' },
  { label: '未知', value: 'unknown' },
]
const canSubmitImage = computed(() => hasRequiredGarmentImage(imageRef.value, form.localImage))
const topRoleApplicable = computed(() => form.categoryCode === 'tops' || form.categoryCode === 'outerwear')
const selectedCategory = computed(() => taxonomy.value?.categories.find(item => item.id === form.categoryId) ?? null)
const subcategoryOptions = computed(() => selectedCategory.value?.subcategories ?? [])
const formLocked = computed(() => saving.value
  || recognitionStatus.value === 'uploading'
  || recognitionStatus.value === 'pending'
  || recognitionStatus.value === 'processing')
const recognitionStatusText = computed(() => ({
  idle: '',
  uploading: '正在上传图片并创建识别任务…',
  pending: '识别任务排队中…',
  processing: '正在识别衣物属性…',
  succeeded: '识别完成，请检查并修改候选信息。',
  failed: recognitionTaskError.value || '识别失败，可重试。',
  timeout: '等待识别超时，可重新查询。',
  error: recognitionTaskError.value || '暂时无法读取任务，请检查网络后重试。',
}[recognitionStatus.value]))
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

function chooseCategory(id: number | null) {
  if (formLocked.value || form.categoryId === id)
    return
  form.categoryId = id
  form.categoryCode = taxonomy.value?.categories.find(category => category.id === id)?.code ?? ''
  form.subcategoryId = null
  if (form.topRole && !topRoleApplicable.value)
    form.topRole = ''
}

async function loadTaxonomy() {
  if (taxonomyState.value === 'loading')
    return
  taxonomyState.value = 'loading'
  try {
    taxonomy.value = await getGarmentTaxonomy()
    taxonomyState.value = 'ready'
    const category = taxonomy.value.categories.find(item => item.id === form.categoryId)
    if (category)
      form.categoryCode = category.code
    if (form.topRole && !topRoleApplicable.value)
      form.topRole = ''
  }
  catch {
    taxonomyState.value = 'error'
  }
}

function currentPageScope(): RecognitionSessionScope | null {
  const employeeId = userStore.userInfo.userId
  const branchId = branchStore.currentBranch?.id
  if (!tokenStore.updateNowTime().hasLogin || !Number.isSafeInteger(employeeId) || employeeId <= 0 || !branchId)
    return null
  return { employeeId, branchId }
}

function resetFormForSessionChange() {
  clearPollTimer()
  clearRecognitionImagesExcept(currentPageScope())
  uni.removeStorageSync(taskStorageKey)
  garmentId.value = null
  recognitionTaskId.value = null
  imageRef.value = null
  compressedImage.value = ''
  form.categoryId = null
  form.categoryCode = ''
  form.subcategoryId = null
  form.colorId = null
  form.secondaryColorId = null
  form.patternId = null
  form.gender = ''
  form.topRole = ''
  form.seasonIds = []
  form.occasionIds = []
  form.source = 'manual'
  form.price = ''
  form.saleStatus = 'unknown'
  form.notes = ''
  form.localImage = ''
  recognitionStatus.value = 'idle'
  recognitionTaskError.value = ''
  candidate.value = null
  confidence.value = {}
  needsReview.value = false
  pollCount.value = 0
  saveError.value = '登录账号或门店已切换，已清除旧会话衣物与图片引用。'
  pageState.value = 'ready'
}

function guardPageScope() {
  const current = currentPageScope()
  if (!current || !isSameRecognitionScope(pageScope, current)) {
    resetFormForSessionChange()
    pageScope = current
    return false
  }
  return true
}

function clearPollTimer() {
  if (pollTimer) {
    clearTimeout(pollTimer)
    pollTimer = null
  }
}

function clearRecoverableTask() {
  if (recognitionTaskId.value && pageScope)
    forgetRecognitionImage(recognitionTaskId.value, pageScope)
  recognitionTaskId.value = null
  uni.removeStorageSync(taskStorageKey)
}

function saveRecoverableTask() {
  const scope = pageScope
  if (!recognitionTaskId.value || !scope || !isSameRecognitionScope(scope, currentPageScope())) {
    uni.removeStorageSync(taskStorageKey)
    return
  }
  const record = createRecognitionRecoveryRecord(recognitionTaskId.value, scope)
  if (record)
    uni.setStorageSync(taskStorageKey, record)
}

function applyRecognitionTask(task: RecognitionTask) {
  if (task.status === 'failed') {
    recognitionStatus.value = 'failed'
    recognitionTaskError.value = task.error_message || '识别失败，可重试。'
    candidate.value = null
    clearPollTimer()
    return
  }
  if (task.status === 'succeeded' && task.result) {
    candidate.value = task.result
    const attributes = task.result.attributes
    applyTaxonomyFields(attributes)
    form.gender = attributes.gender || ''
    form.topRole = attributes.top_role || ''
    form.source = 'recognition'
    form.price = attributes.price == null ? '' : String(attributes.price)
    form.saleStatus = 'unknown'
    form.notes = ''
    confidence.value = task.result.confidence
    needsReview.value = task.result.needs_review
    recognitionStatus.value = 'succeeded'
    recognitionTaskError.value = imageRef.value ? '' : '已恢复任务结果，但原图引用不可恢复，请重新选择图片。'
    clearPollTimer()
    return
  }
  recognitionStatus.value = task.status
}

async function loadRecognitionTask(id: number, ref: string | undefined, scope: RecognitionSessionScope) {
  if (!isSameRecognitionScope(scope, currentPageScope())) {
    guardPageScope()
    return
  }
  recognitionTaskId.value = id
  if (ref) {
    imageRef.value = ref
    try {
      form.localImage = await fetchPrivateImage(ref)
    }
    catch {
      form.localImage = ''
    }
  }
  try {
    const task = await getRecognitionTask(id)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      guardPageScope()
      return
    }
    if (task.is_simulated) {
      recognitionStatus.value = 'error'
      recognitionTaskError.value = '服务端返回了非真实识别任务，此结果不会用于入橱。'
      return
    }
    applyRecognitionTask(task)
    saveRecoverableTask()
    if (task.status === 'pending' || task.status === 'processing')
      startRecognitionPolling()
  }
  catch {
    recognitionStatus.value = 'error'
    recognitionTaskError.value = '无法读取识别任务，请确认任务仍属于当前账号和门店。'
  }
}

function startRecognitionPolling() {
  if (!pageVisible || !recognitionTaskId.value || pollTimer
    || (recognitionStatus.value !== 'pending' && recognitionStatus.value !== 'processing')) {
    return
  }
  const scope = pageScope
  const pollingTaskId = recognitionTaskId.value
  if (!scope || !isSameRecognitionScope(scope, currentPageScope())) {
    guardPageScope()
    return
  }
  pollTimer = setTimeout(async () => {
    pollTimer = null
    if (!pageVisible || !isSameRecognitionScope(scope, currentPageScope()) || recognitionTaskId.value !== pollingTaskId) {
      guardPageScope()
      return
    }
    try {
      const task = await getRecognitionTask(pollingTaskId)
      if (!pageVisible || !isSameRecognitionScope(scope, currentPageScope()) || recognitionTaskId.value !== pollingTaskId) {
        guardPageScope()
        return
      }
      if (task.is_simulated) {
        recognitionStatus.value = 'error'
        recognitionTaskError.value = '服务端返回了非真实识别任务，此结果不会用于入橱。'
        return
      }
      applyRecognitionTask(task)
      if (task.status === 'pending' || task.status === 'processing') {
        pollCount.value += 1
        if (pollCount.value >= 20) {
          recognitionStatus.value = 'timeout'
          clearPollTimer()
        }
        else {
          startRecognitionPolling()
        }
      }
    }
    catch {
      recognitionStatus.value = 'error'
      recognitionTaskError.value = '读取识别进度失败；重新进入页面可恢复任务。'
      clearPollTimer()
    }
  }, 3000)
}

function chooseImage() {
  if (saving.value || pageState.value !== 'ready' || !requireBusinessAccess())
    return
  uni.chooseImage({
    count: 1,
    sizeType: ['original'],
    sourceType: ['album', 'camera'],
    success: (result) => {
      clearPollTimer()
      clearRecoverableTask()
      form.localImage = result.tempFilePaths[0] || ''
      imageRef.value = null
      compressedImage.value = ''
      form.source = 'recognition'
      candidate.value = null
      recognitionStatus.value = 'idle'
      recognitionTaskError.value = ''
      pollCount.value = 0
      void beginRecognition()
    },
  })
}

async function beginRecognition() {
  if (saving.value || !requireBusinessAccess())
    return
  const scope = pageScope
  if (!scope || !isSameRecognitionScope(scope, currentPageScope())) {
    guardPageScope()
    return
  }
  if (!form.localImage && !imageRef.value) {
    uni.showToast({ title: '请先拍摄或选择单件衣物图片', icon: 'none' })
    return
  }
  if (recognitionTaskId.value)
    forgetRecognitionImage(recognitionTaskId.value, scope)
  recognitionTaskId.value = null
  uni.removeStorageSync(taskStorageKey)
  saving.value = true
  recognitionStatus.value = 'uploading'
  recognitionTaskError.value = ''
  try {
    if (!imageRef.value) {
      if (!compressedImage.value)
        compressedImage.value = await compressImage(form.localImage)
      const uploaded = await uploadPrivateImage(compressedImage.value)
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        guardPageScope()
        return
      }
      imageRef.value = uploaded.url
    }
    const created = await createRecognitionTask(imageRef.value)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      guardPageScope()
      return
    }
    if (created.is_simulated) {
      recognitionStatus.value = 'error'
      recognitionTaskError.value = '服务端未创建真实识别任务。'
      return
    }
    recognitionTaskId.value = created.task_id
    rememberRecognitionImage(created.task_id, imageRef.value, scope)
    saveRecoverableTask()
    recognitionStatus.value = created.status
    candidate.value = null
    pollCount.value = 0
    if (created.status === 'pending' || created.status === 'processing')
      startRecognitionPolling()
    else
      await loadRecognitionTask(created.task_id, imageRef.value, scope)
  }
  catch (error) {
    recognitionStatus.value = 'error'
    recognitionTaskError.value = getErrorMessage(error, '上传或创建识别任务失败，已保留图片，可重试。')
  }
  finally {
    saving.value = false
  }
}

async function queryOrRetryRecognition() {
  if (recognitionTaskId.value && (recognitionStatus.value === 'timeout' || recognitionStatus.value === 'error')) {
    const scope = pageScope
    if (!scope || !isSameRecognitionScope(scope, currentPageScope())) {
      guardPageScope()
      return
    }
    const existingTaskId = recognitionTaskId.value
    saving.value = true
    recognitionStatus.value = 'pending'
    recognitionTaskError.value = ''
    try {
      await loadRecognitionTask(existingTaskId, getRememberedRecognitionImage(existingTaskId, scope), scope)
    }
    finally {
      saving.value = false
    }
    return
  }
  await beginRecognition()
}

function switchToManualEntry() {
  clearPollTimer()
  clearRecoverableTask()
  form.source = 'manual'
  recognitionStatus.value = 'idle'
  recognitionTaskError.value = ''
  candidate.value = null
  confidence.value = {}
  needsReview.value = false
  saveError.value = ''
}

function removePhoto() {
  if (saving.value)
    return
  clearPollTimer()
  clearRecoverableTask()
  form.localImage = ''
  compressedImage.value = ''
  imageRef.value = null
  form.source = 'manual'
  recognitionStatus.value = 'idle'
  recognitionTaskError.value = ''
  candidate.value = null
  confidence.value = {}
  needsReview.value = false
  saveError.value = ''
}

function applyTaxonomyFields(item: TaxonomySnapshot) {
  form.categoryId = item.category_id
  form.categoryCode = item.category || ''
  form.subcategoryId = item.subcategory_id
  form.colorId = item.color_id
  form.secondaryColorId = item.secondary_color_id
  form.patternId = item.pattern_id
  form.seasonIds = [...item.season_ids]
  form.occasionIds = [...item.occasion_ids]
}

function applyItem(item: WardrobeItem) {
  applyTaxonomyFields(item)
  form.gender = item.gender || ''
  form.topRole = item.top_role || ''
  form.source = item.source
  form.price = item.price == null ? '' : String(item.price)
  form.saleStatus = item.sale_status || 'unknown'
  form.notes = item.notes || ''
}

async function loadEditItem(id: number) {
  const scope = pageScope
  if (!scope)
    return
  pageState.value = 'loading'
  try {
    const response = await getWardrobeItem(id)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    garmentId.value = response.garment.id
    imageRef.value = response.garment.image_ref
    applyItem(response.garment)
    if (imageRef.value) {
      try {
        form.localImage = await fetchPrivateImage(imageRef.value)
      }
      catch {
        form.localImage = ''
        saveError.value = '原图片暂时无法读取；保存其他属性仍可继续。'
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetFormForSessionChange()
        pageScope = currentPageScope()
        return
      }
    }
    pageState.value = 'ready'
  }
  catch (error) {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    pageState.value = 'error'
    const code = typeof error === 'object' && error !== null && 'code' in error && typeof error.code === 'number'
      ? error.code
      : typeof error === 'object' && error !== null && 'statusCode' in error && typeof error.statusCode === 'number'
        ? error.statusCode
        : 0
    saveError.value = code === 403
      ? '当前账号无权编辑此门店衣物。'
      : code === 404
        ? '衣物不存在或已删除，无法编辑。'
        : '衣物信息加载失败，请检查网络后重试。'
  }
}

onLoad((options) => {
  if (!requireBusinessAccess())
    return
  void loadTaxonomy()
  pageScope = currentPageScope()
  if (!pageScope) {
    pageState.value = 'error'
    saveError.value = '无法确认当前员工和门店身份，请重新登录。'
    return
  }
  const id = Number(options?.id)
  const taskId = Number(options?.taskId)
  const savedValue: unknown = uni.getStorageSync(taskStorageKey)
  const saved = isRecognitionRecoveryRecord(savedValue) && matchesRecognitionRecoveryScope(savedValue, pageScope)
    ? savedValue
    : null
  if (Number.isSafeInteger(id) && id > 0) {
    void loadEditItem(id)
  }
  else if (Number.isSafeInteger(taskId) && taskId > 0) {
    void loadRecognitionTask(taskId, getRememberedRecognitionImage(taskId, pageScope), pageScope)
  }
  else if (saved) {
    void loadRecognitionTask(saved.taskId, getRememberedRecognitionImage(saved.taskId, pageScope), pageScope)
  }
  else if (typeof options?.imageRef === 'string' && options.imageRef) {
    try {
      imageRef.value = decodeURIComponent(options.imageRef)
      void fetchPrivateImage(imageRef.value).then((source) => {
        if (isSameRecognitionScope(pageScope, currentPageScope()))
          form.localImage = source
      }).catch(() => {
        saveError.value = '原图片暂时无法读取，请重新拍摄或选择衣物照片。'
      })
    }
    catch {
      saveError.value = '原图片引用无效，请重新拍摄或选择衣物照片。'
    }
  }
})

onShow(() => {
  pageVisible = true
  guardPageScope()
  if (firstShow.value) {
    firstShow.value = false
    return
  }
  guardPageScope()
  if (recognitionTaskId.value
    && (recognitionStatus.value === 'pending' || recognitionStatus.value === 'processing'
      || recognitionStatus.value === 'timeout' || recognitionStatus.value === 'error')) {
    pollCount.value = 0
    recognitionStatus.value = 'pending'
    startRecognitionPolling()
  }
})

onHide(() => {
  pageVisible = false
  clearPollTimer()
  guardPageScope()
})

onUnload(() => {
  pageVisible = false
  clearPollTimer()
})

async function savePiece() {
  if (saving.value)
    return
  if (!requireBusinessAccess())
    return
  if (!guardPageScope()) {
    uni.showToast({ title: '账号或门店已切换，请重新载入衣物', icon: 'none' })
    return
  }
  const scope = pageScope
  if (!scope)
    return
  if (!branchStore.currentBranch) {
    uni.showToast({ title: '请先确认当前门店身份', icon: 'none' })
    return
  }
  if (form.categoryId === null) {
    uni.showToast({ title: '请选择衣物类别', icon: 'none' })
    return
  }
  if (form.topRole && !topRoleApplicable.value) {
    saveError.value = '上身穿着角色仅适用于上衣和外套'
    return
  }
  if (form.source === 'store_product' && form.price.trim() && (!Number.isFinite(Number(form.price)) || Number(form.price) < 0)) {
    uni.showToast({ title: '请填写有效的非负价格', icon: 'none' })
    return
  }
  if (form.source === 'recognition'
    && (recognitionStatus.value !== 'succeeded' || !recognitionTaskId.value || !imageRef.value)) {
    uni.showToast({ title: '无法恢复识别原图，请重新识别或手动录入', icon: 'none' })
    return
  }
  if (!canSubmitImage.value) {
    saveError.value = garmentId.value
      ? '这件衣物当前没有照片，请先补充衣物照片再保存。'
      : '新建衣物必须先拍摄或选择有效的衣物照片。'
    uni.showToast({ title: saveError.value, icon: 'none' })
    return
  }

  saving.value = true
  saveError.value = ''
  try {
    if (form.localImage && !imageRef.value) {
      const upload = await uploadPrivateImage(form.localImage)
      if (!upload.url) {
        throw new Error('图片上传成功但未返回有效图片引用')
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetFormForSessionChange()
        pageScope = currentPageScope()
        return
      }
      imageRef.value = upload.url
    }

    const payload: WardrobeItemInput = {
      category_id: form.categoryId,
      subcategory_id: form.subcategoryId,
      color_id: form.colorId,
      secondary_color_id: form.secondaryColorId,
      pattern_id: form.patternId,
      gender: form.gender || null,
      top_role: form.topRole || null,
      season_ids: form.seasonIds,
      occasion_ids: form.occasionIds,
      source: form.source,
      notes: form.notes.trim() || null,
      ...(imageRef.value ? { image_ref: imageRef.value } : {}),
      ...(form.source === 'store_product'
        ? {
            price: form.price.trim() ? Number(form.price) : null,
            sale_status: form.saleStatus as 'available' | 'unavailable' | 'unknown',
          }
        : {}),
      ...(form.source === 'recognition' && recognitionTaskId.value
        ? { recognition_task_id: recognitionTaskId.value }
        : {}),
    }

    if (garmentId.value) {
      const editableFields = {
        ...(imageRef.value ? { image_ref: imageRef.value } : {}),
        category_id: payload.category_id,
        subcategory_id: payload.subcategory_id,
        color_id: payload.color_id,
        secondary_color_id: payload.secondary_color_id,
        pattern_id: payload.pattern_id,
        gender: payload.gender,
        top_role: payload.top_role,
        season_ids: payload.season_ids,
        occasion_ids: payload.occasion_ids,
        notes: payload.notes,
        ...(form.source === 'store_product'
          ? { price: payload.price, sale_status: payload.sale_status }
          : {}),
      }
      await updateWardrobeItem(garmentId.value, editableFields)
    }
    else {
      await createWardrobeItem(payload)
    }
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    if (form.source === 'recognition')
      clearRecoverableTask()
    uni.showToast({ title: garmentId.value ? '衣物已更新' : '衣物已添加', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 300)
  }
  catch (error) {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    saveError.value = getErrorMessage(error, '保存失败，已保留表单内容，请检查网络或重试。')
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <view class="add-page min-h-screen px-4 pb-28 pt-5 text-[#252b25]">
    <text class="block text-[40rpx] font-semibold">{{ garmentId ? '编辑门店衣物' : '添加一件门店衣物' }}</text>
    <text class="mt-2 block text-[24rpx] text-[#818a81]">{{ garmentId ? '补充照片后再保存；现存无图衣物补图前不能用于新生图。' : '新建衣物必须先上传有效照片，再填写或确认属性。' }}</text>
    <text v-if="taxonomyState === 'loading'" class="mt-2 block text-[23rpx] text-[#818a81]">分类规则加载中…</text>
    <view v-else-if="taxonomyState === 'error'" class="mt-2 flex items-center gap-2">
      <text class="text-[23rpx] text-[#b54747]">分类规则加载失败，无法选择类别与标签。</text>
      <wd-button size="small" plain @click="loadTaxonomy">
        重试
      </wd-button>
    </view>

    <view class="photo-card mt-5" :class="{ disabled: saving || pageState !== 'ready' }" @click="chooseImage">
      <image v-if="form.localImage" :src="form.localImage" class="preview-image" mode="aspectFit" />
      <view v-else class="photo-placeholder">
        <text class="photo-title">添加衣物照片</text>
        <text class="photo-note">拍照或从相册选择</text>
      </view>
    </view>
    <view class="mt-3 flex flex-wrap gap-2">
      <wd-button size="small" plain :disabled="saving || pageState !== 'ready'" @click="chooseImage">
        选择照片
      </wd-button>
      <wd-button v-if="imageRef && form.localImage" size="small" plain :disabled="saving" @click="removePhoto">
        移除照片
      </wd-button>
    </view>

    <view v-if="pageState === 'loading'" class="mt-6 rounded-[18rpx] bg-white p-4 text-center text-[24rpx] text-[#68756a]">
      正在读取衣物信息…
    </view>
    <view v-else-if="pageState === 'error'" class="mt-6 rounded-[18rpx] bg-white p-4 text-center">
      <text class="block text-[24rpx] text-[#b54747]">{{ saveError || '衣物信息加载失败。' }}</text>
      <wd-button v-if="!recognitionTaskId" class="mt-3" size="small" plain @click="loadEditItem(garmentId || 0)">
        重试
      </wd-button>
    </view>

    <template v-else>
      <view v-if="!garmentId || recognitionStatus !== 'idle' || candidate" class="mt-5 rounded-[18rpx] bg-white p-4">
        <text class="block text-[26rpx] font-semibold">单件衣物识别</text>
        <text class="mt-2 block text-[23rpx]">请先选择并上传一张单件衣物照片。结果仅为候选，确认前不会入橱。</text>
        <view v-if="recognitionStatus === 'uploading' || recognitionStatus === 'pending' || recognitionStatus === 'processing'" class="mt-2 flex items-center gap-2 text-[23rpx]" role="status">
          <view class="loading-spinner" aria-hidden="true" />
          <text>{{ recognitionStatusText }}</text>
        </view>
        <text v-else-if="recognitionStatus !== 'idle'" class="mt-2 block text-[23rpx]" :class="{ 'text-[#b54747]': recognitionStatus === 'failed' || recognitionStatus === 'timeout' || recognitionStatus === 'error' }">{{ recognitionStatusText }}</text>
        <text v-if="recognitionTaskId" class="mt-2 block text-[22rpx] text-[#818a81]">任务编号：{{ recognitionTaskId }}</text>
        <template v-if="candidate">
          <view class="mt-2 flex items-center justify-between">
            <text class="text-[23rpx] font-semibold">检查识别建议</text>
            <text v-if="needsReview" class="review-tag">建议复核</text>
          </view>
          <text class="mt-2 block text-[23rpx]">候选属性均需人工复核，可修改后确认。</text>
          <text v-if="confidenceEntries.length" class="mt-2 block text-[23rpx]">
            候选置信度：{{ confidenceEntries.map(entry => `${entry.label} ${entry.value}%`).join('；') }}（{{ needsReview ? '建议逐项复核' : '可复核确认' }}）
          </text>
        </template>
        <view v-if="recognitionStatus === 'failed' || recognitionStatus === 'timeout' || recognitionStatus === 'error'" class="mt-3 flex flex-wrap gap-2">
          <wd-button size="small" plain :loading="saving" :disabled="saving || (!recognitionTaskId && !form.localImage && !imageRef)" @click="queryOrRetryRecognition">
            {{ recognitionStatus === 'failed' ? '重试识别' : '重新查询 / 重试识别' }}
          </wd-button>
          <wd-button v-if="recognitionStatus === 'failed'" size="small" plain :disabled="saving" @click="switchToManualEntry">
            改为手动录入
          </wd-button>
        </view>
      </view>

      <view class="mt-6 overflow-hidden rounded-[18rpx] bg-white px-4">
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">分类 *</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect :model-value="form.categoryId" :options="taxonomy?.categories ?? []" :disabled="formLocked" @update:model-value="chooseCategory" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">二级分类</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.subcategoryId" :options="subcategoryOptions" :disabled="formLocked || !selectedCategory" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">主色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.colorId" :options="taxonomy?.colors ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">辅色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.secondaryColorId" :options="taxonomy?.colors ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">图案</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.patternId" :options="taxonomy?.patterns ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">适用性别</text>
          <view class="garment-form-field-content mt-2 w-full">
            <view class="flex flex-wrap justify-start gap-1">
              <wd-button v-for="(label, value) in garmentGenderLabels" :key="value" size="small" :disabled="formLocked" :type="form.gender === value ? 'primary' : 'default'" :variant="form.gender === value ? 'base' : 'plain'" @click="form.gender = value">
                {{ label }}
              </wd-button>
            </view>
          </view>
        </view>
        <view v-if="topRoleApplicable" class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">上身角色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <view class="flex flex-wrap justify-start gap-1">
              <wd-button v-for="(label, value) in topRoleLabels" :key="value" size="small" :disabled="formLocked" :type="form.topRole === value ? 'primary' : 'default'" :variant="form.topRole === value ? 'base' : 'plain'" @click="form.topRole = value">
                {{ label }}
              </wd-button>
            </view>
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">季节</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomyMultiSelect v-model="form.seasonIds" :options="taxonomy?.seasons ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">场合</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomyMultiSelect v-model="form.occasionIds" :options="taxonomy?.occasions ?? []" :disabled="formLocked" />
          </view>
        </view>
        <template v-if="form.source === 'store_product'">
          <view class="garment-form-field border-b border-[#f0f1ec] py-3">
            <text class="garment-form-field-title block text-[25rpx]">参考价格</text>
            <view class="garment-form-field-content mt-2 w-full">
              <input v-model="form.price" :disabled="formLocked" class="form-input" type="digit" placeholder="可选，单位元">
            </view>
          </view>
          <view class="garment-form-field border-b border-[#f0f1ec] py-3">
            <text class="garment-form-field-title block text-[25rpx]">可售状态</text>
            <view class="garment-form-field-content mt-2 w-full">
              <view class="flex flex-wrap justify-start gap-1">
                <wd-button v-for="option in saleStatusOptions" :key="option.value" size="small" :disabled="formLocked" :type="form.saleStatus === option.value ? 'primary' : 'default'" :variant="form.saleStatus === option.value ? 'base' : 'plain'" @click="form.saleStatus = option.value">
                  {{ option.label }}
                </wd-button>
              </view>
            </view>
          </view>
        </template>
        <view class="garment-form-field py-3">
          <text class="garment-form-field-title block text-[25rpx]">备注</text>
          <view class="garment-form-field-content mt-2 w-full">
            <textarea v-model="form.notes" :disabled="formLocked" class="form-textarea" :maxlength="5000" placeholder="可选" auto-height />
          </view>
        </view>
      </view>
      <text v-if="saveError" class="mt-4 block text-[24rpx] text-red-600">{{ saveError }}</text>
      <wd-button
        v-if="pageState === 'ready'"
        class="save-button mt-6 w-full"
        type="primary"
        size="large"
        round
        :loading="saving"
        :disabled="saving || !canSubmitImage || (form.source === 'recognition' && (recognitionStatus !== 'succeeded' || !imageRef))"
        @click="savePiece"
      >
        {{ saving ? '正在保存…' : '保存衣物' }}
      </wd-button>
    </template>
  </view>
</template>

<style scoped>
.add-page {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  background: #f1f1f1;
}
.photo-card {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 25vh;
  overflow: hidden;
  border-radius: 18rpx;
  background: #e9ebe4;
}
.photo-card.disabled {
  opacity: 0.6;
}
.preview-image {
  width: 100%;
  height: 100%;
}
.photo-placeholder {
  display: flex;
  flex-direction: column;
  align-items: center;
  color: #899189;
}
.photo-title {
  font-size: 24rpx;
}
.photo-note {
  margin-top: 8rpx;
  color: #9aa39a;
  font-size: 22rpx;
}
.review-tag {
  padding: 6rpx 12rpx;
  border-radius: 20rpx;
  color: #90513d;
  background: #faeee8;
  font-size: 20rpx;
}
.form-input {
  width: 100%;
  height: 64rpx;
  padding: 0 20rpx;
  border-radius: 12rpx;
  background: #f7f8f5;
  color: #252b25;
  font-size: 24rpx;
  box-sizing: border-box;
}
.form-textarea {
  width: 100%;
  min-height: 140rpx;
  padding: 16rpx 20rpx;
  border-radius: 12rpx;
  background: #f7f8f5;
  color: #252b25;
  font-size: 24rpx;
  box-sizing: border-box;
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
</style>
