<script setup lang="ts">
import type { GarmentTaxonomy, TaxonomyOption, TaxonomySnapshot } from '@/api/taxonomy'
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
import { garmentGenderLabels, topRoleLabels } from './garment-labels'

definePage({ style: { navigationBarTitleText: '门店衣物' } })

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
  brand: '',
  size: '',
  price: '',
  saleStatus: 'unknown',
  notes: '',
  localImage: '',
})
type PickerField = 'category' | 'subcategory' | 'color' | 'secondaryColor' | 'pattern'
const pickerField = ref<PickerField | null>(null)
const pickerVisible = computed({
  get: () => pickerField.value !== null,
  set: (visible: boolean) => {
    if (!visible)
      pickerField.value = null
  },
})
const canSubmitImage = computed(() => hasRequiredGarmentImage(imageRef.value, form.localImage))
const topRoleApplicable = computed(() => form.categoryCode === 'tops' || form.categoryCode === 'outerwear')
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

function taxonomyOptions(options: TaxonomyOption[] | undefined) {
  return (options ?? []).map(option => ({ label: option.label, value: String(option.id) }))
}

function optionalTaxonomyOptions(options: TaxonomyOption[] | undefined) {
  return [{ label: '不设置', value: '' }, ...taxonomyOptions(options)]
}

const pickerColumns = computed(() => {
  const category = taxonomy.value?.categories.find(item => item.id === form.categoryId)
  switch (pickerField.value) {
    case 'category':
      return [{ label: '请选择', value: '' }, ...taxonomyOptions(taxonomy.value?.categories)]
    case 'subcategory':
      return optionalTaxonomyOptions(category?.subcategories)
    case 'color':
    case 'secondaryColor':
      return optionalTaxonomyOptions(taxonomy.value?.colors)
    case 'pattern':
      return optionalTaxonomyOptions(taxonomy.value?.patterns)
    default:
      return []
  }
})

const pickerTitle = computed(() => ({
  category: '选择类别',
  subcategory: '选择子类别',
  color: '选择主色',
  secondaryColor: '选择辅色',
  pattern: '选择图案',
} as Record<PickerField, string>)[pickerField.value ?? 'category'])

function pickerIdValue(field: PickerField) {
  switch (field) {
    case 'category':
      return form.categoryId
    case 'subcategory':
      return form.subcategoryId
    case 'color':
      return form.colorId
    case 'secondaryColor':
      return form.secondaryColorId
    case 'pattern':
      return form.patternId
  }
}

function setPickerId(field: PickerField, id: number | null) {
  switch (field) {
    case 'category': {
      if (form.categoryId === id)
        return
      form.categoryId = id
      form.categoryCode = taxonomy.value?.categories.find(category => category.id === id)?.code ?? ''
      form.subcategoryId = null
      if (form.topRole && !topRoleApplicable.value)
        form.topRole = ''
      break
    }
    case 'subcategory':
      form.subcategoryId = id
      break
    case 'color':
      form.colorId = id
      break
    case 'secondaryColor':
      form.secondaryColorId = id
      break
    case 'pattern':
      form.patternId = id
      break
  }
}

const pickerValue = computed({
  get: () => {
    const field = pickerField.value
    if (!field)
      return []
    const id = pickerIdValue(field)
    return [id === null ? '' : String(id)]
  },
  set: (values: string[]) => {
    const field = pickerField.value
    if (!field)
      return
    const value = values[0] || ''
    setPickerId(field, value ? Number(value) : null)
  },
})

function optionLabel(options: TaxonomyOption[] | undefined, id: number | null, emptyLabel: string) {
  if (id === null)
    return emptyLabel
  return options?.find(option => option.id === id)?.label ?? '已选'
}

const categoryDisplay = computed(() => optionLabel(taxonomy.value?.categories, form.categoryId, '请选择'))
const subcategoryDisplay = computed(() => {
  if (form.categoryId === null)
    return '请先选择类别'
  const category = taxonomy.value?.categories.find(item => item.id === form.categoryId)
  return optionLabel(category?.subcategories, form.subcategoryId, '未设置')
})
const colorDisplay = computed(() => optionLabel(taxonomy.value?.colors, form.colorId, '未设置'))
const secondaryColorDisplay = computed(() => optionLabel(taxonomy.value?.colors, form.secondaryColorId, '未设置'))
const patternDisplay = computed(() => optionLabel(taxonomy.value?.patterns, form.patternId, '未设置'))

function openPicker(field: PickerField) {
  if (saving.value)
    return
  if (!taxonomy.value) {
    uni.showToast({ title: '分类规则尚未加载，请稍后重试', icon: 'none' })
    return
  }
  if (field === 'subcategory' && form.categoryId === null) {
    uni.showToast({ title: '请先选择衣物类别', icon: 'none' })
    return
  }
  pickerField.value = field
}

function toggleId(list: number[], id: number) {
  const index = list.indexOf(id)
  if (index >= 0)
    list.splice(index, 1)
  else
    list.push(id)
}

function toggleSeason(id: number) {
  toggleId(form.seasonIds, id)
}

function toggleOccasion(id: number) {
  toggleId(form.occasionIds, id)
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
  form.brand = ''
  form.size = ''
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
    form.brand = attributes.brand || ''
    form.size = attributes.size || ''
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

function chooseSource(source: 'manual' | 'store_product') {
  if (!saving.value && !garmentId.value) {
    form.source = source
    if (recognitionTaskId.value) {
      clearRecoverableTask()
      recognitionStatus.value = 'idle'
      candidate.value = null
    }
  }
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
  form.brand = item.brand || ''
  form.size = item.size || ''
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
      brand: form.brand.trim() || null,
      size: form.size.trim() || null,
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
        brand: payload.brand,
        size: payload.size,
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
  <view class="add-page">
    <view class="intro">
      <text class="eyebrow">{{ garmentId ? 'EDIT PIECE' : 'NEW PIECE' }}</text>
      <text class="title">{{ garmentId ? '编辑门店衣物' : '添加一件门店衣物' }}</text>
      <text class="desc">{{ garmentId ? '补充照片后再保存；现存无图衣物补图前不能用于新生图。' : '新建衣物必须先上传有效照片，再填写或确认属性。' }}</text>
    </view>

    <view class="photo-card" :class="{ disabled: saving || pageState !== 'ready' }" @click="chooseImage">
      <image v-if="form.localImage" :src="form.localImage" class="preview-image" mode="aspectFill" />
      <view v-else class="photo-placeholder">
        <text class="photo-icon">＋</text><text class="photo-title">添加衣物照片</text><text class="photo-note">拍照或从相册选择</text>
      </view>
    </view>
    <wd-button v-if="imageRef && form.localImage" block variant="plain" :disabled="saving" @click="removePhoto">
      移除照片
    </wd-button>

    <view v-if="recognitionStatusText" class="task-status" :class="`status-${recognitionStatus}`">
      <view v-if="recognitionStatus === 'uploading' || recognitionStatus === 'pending' || recognitionStatus === 'processing'" class="loading-indicator" role="status">
        <view class="loading-spinner" aria-hidden="true" />
        <text>{{ recognitionStatusText }}</text>
      </view>
      <text v-else>{{ recognitionStatusText }}</text>
      <text v-if="recognitionTaskId" class="task-id">任务编号：{{ recognitionTaskId }}</text>
    </view>
    <view v-if="recognitionStatus === 'failed' || recognitionStatus === 'timeout' || recognitionStatus === 'error'" class="recognition-actions">
      <wd-button block type="primary" :loading="saving" :disabled="saving || (!recognitionTaskId && !form.localImage && !imageRef)" @click="queryOrRetryRecognition">
        {{ recognitionStatus === 'failed' ? '重试识别' : '重新查询 / 重试识别' }}
      </wd-button>
      <wd-button v-if="recognitionStatus === 'failed'" block variant="plain" :disabled="saving" @click="switchToManualEntry">
        改为手动录入
      </wd-button>
    </view>
    <view v-if="candidate" class="candidate-summary">
      <view class="candidate-heading">
        <text class="candidate-title">检查识别建议</text>
        <text v-if="needsReview" class="review-tag">建议复核</text>
      </view>
      <view v-if="confidenceEntries.length" class="confidence-list">
        <text v-for="entry in confidenceEntries" :key="entry.label" class="confidence-pill">{{ entry.label }} {{ entry.value }}%</text>
      </view>
    </view>

    <view v-if="pageState === 'loading'" class="form-card status-card">
      正在读取衣物信息…
    </view>
    <view v-else-if="pageState === 'error'" class="form-card status-card">
      <text>{{ saveError || '衣物信息加载失败。' }}</text>
      <wd-button v-if="!recognitionTaskId" class="manual-button" size="small" @click="loadEditItem(garmentId || 0)">
        重试
      </wd-button>
    </view>

    <template v-else>
      <view v-if="taxonomyState === 'error'" class="taxonomy-error">
        分类规则加载失败，无法选择类别与标签。{{ ' ' }}<text class="retry-link" @click="loadTaxonomy">点击重试</text>
      </view>
      <view class="form-card">
        <wd-cell title="类别" :value="categoryDisplay" is-link clickable @click="openPicker('category')" />
        <wd-cell title="子类别" :value="subcategoryDisplay" is-link clickable @click="openPicker('subcategory')" />
        <wd-cell title="主色" :value="colorDisplay" is-link clickable @click="openPicker('color')" />
        <view class="source-row">
          <text class="source-label">适用性别</text>
          <text :class="{ selected: form.gender === '' }" @click="form.gender = ''">未设置</text>
          <text v-for="(label, value) in garmentGenderLabels" :key="value" :class="{ selected: form.gender === value }" @click="form.gender = value">{{ label }}</text>
        </view>
        <view v-if="topRoleApplicable" class="source-row">
          <text class="source-label">上身角色</text>
          <text :class="{ selected: form.topRole === '' }" @click="form.topRole = ''">未设置</text>
          <text v-for="(label, value) in topRoleLabels" :key="value" :class="{ selected: form.topRole === value }" @click="form.topRole = value">{{ label }}</text>
        </view>
        <view class="source-row">
          <text class="source-label">适用季节</text>
          <text :class="{ selected: !form.seasonIds.length }" @click="form.seasonIds = []">不限</text>
          <text v-for="season in taxonomy?.seasons || []" :key="season.id" :class="{ selected: form.seasonIds.includes(season.id) }" @click="toggleSeason(season.id)">{{ season.label }}</text>
        </view>
      </view>

      <view class="extra-card">
        <text class="extra-title">更多属性（选填）</text>
        <wd-cell title="辅色" :value="secondaryColorDisplay" is-link clickable @click="openPicker('secondaryColor')" />
        <wd-cell title="图案" :value="patternDisplay" is-link clickable @click="openPicker('pattern')" />
        <view class="source-row">
          <text class="source-label">适用场合</text>
          <text :class="{ selected: !form.occasionIds.length }" @click="form.occasionIds = []">不限</text>
          <text v-for="occasion in taxonomy?.occasions || []" :key="occasion.id" :class="{ selected: form.occasionIds.includes(occasion.id) }" @click="toggleOccasion(occasion.id)">{{ occasion.label }}</text>
        </view>
        <wd-input v-model="form.brand" :disabled="saving" label="品牌" placeholder="选填" />
        <wd-input v-model="form.size" :disabled="saving" label="尺码" placeholder="选填" />
        <wd-input v-model="form.notes" :disabled="saving" label="备注" placeholder="选填" />
        <template v-if="!garmentId">
          <view class="source-row">
            <text :class="{ selected: form.source === 'manual' }" @click="chooseSource('manual')">手动录入</text>
            <text :class="{ selected: form.source === 'store_product' }" @click="chooseSource('store_product')">门店商品候选</text>
          </view>
        </template>
        <template v-else>
          <wd-cell title="衣物来源" :value="form.source === 'store_product' ? '门店商品候选' : form.source === 'recognition' ? '识别录入' : '手动录入'" />
        </template>
        <template v-if="form.source === 'store_product'">
          <wd-input v-model="form.price" :disabled="saving" label="参考价格" type="digit" placeholder="选填，单位元" />
          <wd-cell title="可售状态" :value="form.saleStatus === 'available' ? '可售' : form.saleStatus === 'unavailable' ? '不可售' : '未知'" />
          <view class="source-row">
            <text v-for="status in ['available', 'unavailable', 'unknown']" :key="status" :class="{ selected: form.saleStatus === status }" @click="form.saleStatus = status">{{ status === 'available' ? '可售' : status === 'unavailable' ? '不可售' : '未知' }}</text>
          </view>
        </template>
        <text v-if="saveError" class="save-error">{{ saveError }}</text>
      </view>
    </template>

    <wd-picker v-model="pickerValue" v-model:visible="pickerVisible" :columns="pickerColumns" :title="pickerTitle" />
    <wd-button
      v-if="pageState === 'ready'"
      class="save-button"
      type="primary"
      size="large"
      round
      :loading="saving"
      :disabled="saving || !canSubmitImage || (form.source === 'recognition' && (recognitionStatus !== 'succeeded' || !imageRef))"
      @click="savePiece"
    >
      {{ saving ? '正在保存…' : '保存衣物 ↗' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.add-page {
  --wot-cell-bg: #fff;
  --wot-cell-padding: 24rpx 0;
  --wot-cell-title-font-size: 27rpx;
  --wot-cell-title-color: #252b25;
  --wot-cell-border-color: #f0f1ec;
  --wot-cell-value-color: #536751;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  padding: 34rpx 32rpx 170rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
}
.intro {
  display: flex;
  flex-direction: column;
}
.eyebrow {
  font-size: 23rpx;
  color: #8a938a;
  letter-spacing: 2rpx;
}
.title {
  margin-top: 14rpx;
  font-size: 40rpx;
  line-height: 1.3;
  font-weight: 650;
}
.desc {
  margin-top: 12rpx;
  font-size: 26rpx;
  line-height: 1.5;
  color: #818a81;
}
.photo-card {
  height: 300rpx;
  margin-top: 30rpx;
  overflow: hidden;
  border-radius: 18rpx;
  background: #e9ebe4;
}
.preview-image {
  width: 100%;
  height: 100%;
}
.photo-placeholder {
  height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  color: #798579;
}
.photo-icon {
  font-size: 54rpx;
  line-height: 1;
}
.photo-title {
  margin-top: 16rpx;
  font-size: 29rpx;
}
.photo-note {
  margin-top: 8rpx;
  font-size: 23rpx;
  color: #9aa39a;
}
.form-card {
  margin-top: 28rpx;
  overflow: hidden;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.save-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  bottom: calc(66px + env(safe-area-inset-bottom));
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
.form-card {
  --wot-cell-padding: 24rpx;
  --wot-cell-border-margin-horizontal: 24rpx;
}
.extra-card {
  margin-top: 28rpx;
  padding: 20rpx 24rpx;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.extra-title {
  display: block;
  padding: 10rpx 0;
  color: #596e5d;
  font-size: 26rpx;
  font-weight: 600;
}
.source-row {
  display: flex;
  flex-wrap: wrap;
  gap: 14rpx;
  margin: 18rpx 0;
}
.source-row text {
  padding: 12rpx 18rpx;
  border-radius: 30rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 23rpx;
}
.source-row .selected {
  background: #e2ebe1;
  color: #46624d;
}
.source-label {
  padding-left: 0 !important;
  background: transparent !important;
  color: #252b25 !important;
  font-weight: 600;
}
.status-card {
  margin-top: 28rpx;
  padding: 32rpx;
  color: #68756a;
  line-height: 1.6;
}
.manual-button {
  margin-top: 20rpx;
}
.save-error {
  display: block;
  margin: 20rpx 0;
  color: #a64b42;
  font-size: 24rpx;
}
.photo-card.disabled {
  opacity: 0.6;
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
.status-failed,
.status-error,
.status-timeout {
  color: #8e493f;
  background: #f6e8e5;
}
.task-id {
  color: #8b948b;
  font-size: 21rpx;
}
.recognition-actions {
  display: flex;
  flex-direction: column;
  gap: 14rpx;
  margin-top: 24rpx;
}
.candidate-summary {
  margin-top: 28rpx;
  padding: 24rpx;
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
.confidence-list {
  display: flex;
  flex-wrap: wrap;
  gap: 10rpx;
  margin-top: 16rpx;
}
.confidence-pill {
  padding: 8rpx 12rpx;
  border-radius: 22rpx;
  color: #536751;
  background: #edf2eb;
  font-size: 20rpx;
}
</style>
