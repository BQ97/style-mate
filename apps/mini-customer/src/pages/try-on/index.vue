<script setup lang="ts">
import type { OutfitDetail } from '@/api/outfit'
import type { CustomerSubject, DefaultCustomerSubject, TryOnInput, TryOnTask } from '@/api/try-on'
import { IMAGE_PRIVACY_NOTICE, isPublicImagePath, publicImageUrl } from '@/api/customer-image'
import { getDailyUsage, getOutfit, listOutfits } from '@/api/outfit'
import { getProducts } from '@/api/styling'
import { createTryOnTask, deleteTryOnTask, dismissTryOnBinding, getCustomerSubject, getDefaultCustomerSubject, getTryOnTask, listTryOnTasks, retryCustomerSubject, routeId, setDefaultCustomerSubject, uploadCustomerSubject } from '@/api/try-on'
import { getWardrobePage } from '@/api/wardrobe'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { useTokenStore } from '@/store/token'

definePage({ style: { navigationBarTitleText: '本人虚拟试穿' } })

interface Piece { id: number, category_label: string, color_label: string | null, image_ref: string | null }
const token = useTokenStore()
const session = () => token.hasLogin ? token.validToken : ''
const personPhoto = reactive({ localPath: '', status: '' as 'empty' | 'choosing' | 'uploading' | 'succeeded' | 'failed', error: '', progress: 0 })
const subject = ref<CustomerSubject | null>(null)
const defaultSubject = ref<DefaultCustomerSubject | null>(null)
const applyDefaultSubject = ref(false)
const bindingPrompt = ref(false)
const mode = ref<'outfit' | 'personal' | 'product'>('outfit')
const selectedOutfit = ref<OutfitDetail | null>(null)
const selectedPieces = ref<Piece[]>([])
const choices = ref<Piece[]>([])
const outfits = ref<OutfitDetail['outfit'][]>([])
const choicePage = ref(0)
const choiceLast = ref(1)
const choiceLoading = ref(false)
const history = ref<TryOnTask[]>([])
const historyPage = ref(0)
const historyLast = ref(1)
const historyLoading = ref(false)
const current = ref<TryOnTask | null>(null)
const resultImageFailed = ref(false)
const usage = ref<Awaited<ReturnType<typeof getDailyUsage>> | null>(null)
const busy = ref(false)
const generating = ref(false)
const createUncertain = ref(false)
const uncertainHistoryChecked = ref(false)
const error = ref('')
const choiceError = ref('')
const historyError = ref('')
let revision = 0
let choiceRevision = 0
let detailRevision = 0
let selectionRevision = 0
let historyRevision = 0
let usageRevision = 0
let taskTimer: ReturnType<typeof setTimeout> | undefined
let subjectTimer: ReturnType<typeof setTimeout> | undefined
let visible = false
let photoRevision = 0
let subjectRevision = 0
const submitLocked = computed(() => busy.value || createUncertain.value
  || personPhoto.status === 'choosing' || personPhoto.status === 'uploading'
  || (!!personPhoto.localPath && personPhoto.status !== 'succeeded'))

function message(e: unknown, fallback: string) {
  return e && typeof e === 'object' && 'message' in e && typeof e.message === 'string' ? e.message : fallback
}
function active(start: string, rev: number) {
  return !!start && session() === start && rev === revision
}
function clearChoices() {
  choiceRevision++
  choices.value = []
  outfits.value = []
  choicePage.value = 0
  choiceLast.value = 1
  choiceLoading.value = false
  choiceError.value = ''
}
function stopTaskPolling() {
  if (taskTimer)
    clearTimeout(taskTimer)
  taskTimer = undefined
  detailRevision++
}
function stopSubjectPolling() {
  subjectRevision++
  if (subjectTimer)
    clearTimeout(subjectTimer)
  subjectTimer = undefined
}
function reset() {
  revision++
  photoRevision++
  stopTaskPolling()
  stopSubjectPolling()
  selectionRevision++
  historyRevision++
  usageRevision++
  clearChoices()
  Object.assign(personPhoto, { localPath: '', status: 'empty', error: '', progress: 0 })
  subject.value = null
  applyDefaultSubject.value = false
  defaultSubject.value = null
  bindingPrompt.value = false
  selectedOutfit.value = null
  selectedPieces.value = []
  history.value = []
  historyPage.value = 0
  historyLast.value = 1
  historyLoading.value = false
  current.value = null
  resultImageFailed.value = false
  usage.value = null
  busy.value = false
  generating.value = false
  createUncertain.value = false
  uncertainHistoryChecked.value = false
  error.value = ''
  historyError.value = ''
  mode.value = 'outfit'
}
watch(session, reset, { flush: 'sync' })
onUnload(reset)

async function loadDefaultSubject() {
  if (!token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  try {
    const result = await getDefaultCustomerSubject()
    if (active(start, rev))
      defaultSubject.value = result
  }
  catch (e) {
    if (active(start, rev))
      error.value = message(e, '默认主体加载失败')
  }
}
function choosePersonPhoto() {
  if (busy.value || personPhoto.status === 'choosing' || personPhoto.status === 'uploading' || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const photoRequest = ++photoRevision
  personPhoto.status = 'choosing'
  personPhoto.error = ''
  uni.chooseMedia({
    count: 1,
    mediaType: ['image'],
    success(result) {
      if (!active(start, rev) || photoRequest !== photoRevision)
        return
      const file = result.tempFiles[0]
      if (!file?.tempFilePath || !Number.isSafeInteger(file.size) || file.size <= 0 || file.size > 10 * 1024 * 1024) {
        personPhoto.status = 'failed'
        personPhoto.error = '请选择不超过 10 MB 的本人照片'
        return
      }
      personPhoto.localPath = file.tempFilePath
      personPhoto.status = 'empty'
      subject.value = null
      void uploadPersonPhoto()
    },
    fail() {
      if (active(start, rev) && photoRequest === photoRevision) {
        personPhoto.status = 'failed'
        personPhoto.error = '未能选择本人照片，请重试'
      }
    },
  })
}
function handleSubjectResult(result: CustomerSubject, start: string, rev: number, photoRequest: number) {
  if (!active(start, rev) || photoRequest !== photoRevision || subject.value?.subject_id !== result.subject_id)
    return
  subject.value = result
  if (result.status === 'succeeded') {
    personPhoto.status = 'succeeded'
    personPhoto.error = ''
    void submit()
  }
  else if (result.status === 'failed') {
    personPhoto.status = 'failed'
    personPhoto.error = result.error_message || '主体分析失败，可重试'
  }
  else {
    personPhoto.status = 'uploading'
    personPhoto.error = ''
    void pollSubject(result.subject_id, start, rev, photoRequest)
  }
}
async function pollSubject(subjectId: number, start: string, rev: number, photoRequest: number) {
  stopSubjectPolling()
  const request = subjectRevision
  if (!visible || !active(start, rev) || photoRequest !== photoRevision || subject.value?.subject_id !== subjectId)
    return
  try {
    const result = await getCustomerSubject(subjectId)
    if (!visible || !active(start, rev) || photoRequest !== photoRevision || request !== subjectRevision || subject.value?.subject_id !== subjectId)
      return
    if (result.status === 'pending' || result.status === 'processing') {
      subject.value = result
      personPhoto.status = 'uploading'
      subjectTimer = setTimeout(() => void pollSubject(subjectId, start, rev, photoRequest), 2000)
      return
    }
    handleSubjectResult(result, start, rev, photoRequest)
  }
  catch (e) {
    if (visible && active(start, rev) && photoRequest === photoRevision && request === subjectRevision && subject.value?.subject_id === subjectId) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '主体分析查询失败，请重试')
    }
  }
}
async function uploadPersonPhoto() {
  if (!personPhoto.localPath || personPhoto.status === 'uploading' || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const filePath = personPhoto.localPath
  const photoRequest = photoRevision
  personPhoto.status = 'uploading'
  personPhoto.error = ''
  try {
    const result = await uploadCustomerSubject(filePath)
    if (!active(start, rev) || photoRequest !== photoRevision || personPhoto.localPath !== filePath)
      return
    subject.value = result
    handleSubjectResult(result, start, rev, photoRequest)
  }
  catch (e) {
    if (active(start, rev) && photoRequest === photoRevision && personPhoto.localPath === filePath) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '本人照片上传或主体分析失败')
    }
  }
}
async function retryPersonSubject() {
  if (!subject.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const subjectId = subject.value.subject_id
  const photoRequest = photoRevision
  personPhoto.status = 'uploading'
  try {
    const result = await retryCustomerSubject(subjectId)
    if (!active(start, rev) || subject.value?.subject_id !== subjectId)
      return
    subject.value = result
    handleSubjectResult(result, start, rev, photoRequest)
  }
  catch (e) {
    if (active(start, rev) && subject.value?.subject_id === subjectId) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '主体分析重试失败')
    }
  }
}

async function loadUsage() {
  if (!token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = ++usageRevision
  try {
    const result = await getDailyUsage()
    if (active(start, rev) && request === usageRevision)
      usage.value = result
  }
  catch (e) {
    if (active(start, rev) && request === usageRevision) {
      usage.value = null
      error.value = message(e, '额度加载失败')
    }
  }
}
async function loadChoices() {
  if (choiceLoading.value || choicePage.value >= choiceLast.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = choiceRevision
  const next = choicePage.value + 1
  const kind = mode.value
  choiceLoading.value = true
  choiceError.value = ''
  try {
    if (kind === 'outfit') {
      const result = await listOutfits(next, 'saved')
      if (!active(start, rev) || request !== choiceRevision)
        return
      outfits.value.push(...result.data)
      choiceLast.value = result.lastPage
    }
    else {
      const result = kind === 'personal'
        ? await getWardrobePage(next, 20, {})
        : await getProducts(next)
      if (!active(start, rev) || request !== choiceRevision)
        return
      choices.value.push(...result.data.map(item => ({ id: item.id, category_label: item.category_label, color_label: item.color_label, image_ref: item.image_ref })))
      choiceLast.value = 'lastPage' in result ? result.lastPage : result.last_page
    }
    choicePage.value = next
  }
  catch (e) {
    if (active(start, rev) && request === choiceRevision)
      choiceError.value = message(e, '加载选择项失败')
  }
  finally {
    if (active(start, rev) && request === choiceRevision)
      choiceLoading.value = false
  }
}
function switchMode(value: typeof mode.value) {
  if (busy.value)
    return
  const changingType = (mode.value === 'outfit') !== (value === 'outfit')
  mode.value = value
  if (changingType) {
    selectedOutfit.value = null
    selectedPieces.value = []
  }
  selectionRevision++
  clearChoices()
  void loadChoices()
}
async function selectOutfit(id: number) {
  if (busy.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = ++selectionRevision
  selectedOutfit.value = null
  choiceError.value = ''
  try {
    const result = await getOutfit(id)
    if (!active(start, rev) || request !== selectionRevision || mode.value !== 'outfit')
      return
    if (result.outfit.status !== 'saved' || result.items.length < 1 || result.items.length > 4
      || result.items.some(item => !isPublicImagePath(item.item_snapshot.image_ref))) {
      throw new Error('请选择包含 1–4 件有图片衣物的已保存方案')
    }
    selectedOutfit.value = result
  }
  catch (e) {
    if (active(start, rev) && request === selectionRevision)
      choiceError.value = message(e, '方案不可用')
  }
}
function togglePiece(item: Piece) {
  if (busy.value)
    return
  const index = selectedPieces.value.findIndex(piece => piece.id === item.id)
  if (index >= 0) {
    selectedPieces.value.splice(index, 1)
    return
  }
  if (!isPublicImagePath(item.image_ref)) {
    choiceError.value = '衣物缺少可用图片，请先补图'
    return
  }
  if (selectedPieces.value.length >= 4) {
    choiceError.value = '一次最多选择 4 件衣物'
    return
  }
  choiceError.value = ''
  selectedPieces.value.push(item)
}
async function loadHistory() {
  if (historyLoading.value || historyPage.value >= historyLast.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = historyRevision
  historyLoading.value = true
  historyError.value = ''
  try {
    const result = await listTryOnTasks(historyPage.value + 1)
    if (!active(start, rev) || request !== historyRevision)
      return
    history.value.push(...result.data)
    historyPage.value++
    historyLast.value = result.lastPage
  }
  catch (e) {
    if (active(start, rev) && request === historyRevision)
      historyError.value = message(e, '加载历史失败')
  }
  finally {
    if (active(start, rev) && request === historyRevision)
      historyLoading.value = false
  }
}
async function refreshHistory() {
  historyRevision++
  history.value = []
  historyPage.value = 0
  historyLast.value = 1
  historyLoading.value = false
  await loadHistory()
  if (createUncertain.value)
    uncertainHistoryChecked.value = !historyError.value
}
async function openTask(id: number) {
  if (!token.ensureValidSession())
    return
  stopTaskPolling()
  const start = session()
  const rev = revision
  const request = detailRevision
  current.value = null
  bindingPrompt.value = false
  resultImageFailed.value = false
  error.value = ''
  await loadTask(id, start, rev, request)
}
async function loadTask(id: number, start: string, rev: number, request: number) {
  try {
    const result = await getTryOnTask(id)
    if (!visible || !active(start, rev) || request !== detailRevision)
      return
    current.value = result
    history.value = history.value.map(item => item.task_id === result.task_id ? result : item)
    if (result.status === 'succeeded' && result.binding_status === 'replacement_pending')
      bindingPrompt.value = true
    if (result.status === 'succeeded' && result.binding_status === 'bound' && result.subject_id) {
      if (subject.value?.subject_id === result.subject_id) {
        defaultSubject.value = { subject_id: result.subject_id, status: 'succeeded', image_url: subject.value.image_url }
      }
      else {
        void loadDefaultSubject()
      }
    }
    if (result.status === 'pending' || result.status === 'processing') {
      taskTimer = setTimeout(() => {
        taskTimer = undefined
        void loadTask(id, start, rev, request)
      }, 3000)
    }
  }
  catch (e) {
    if (visible && active(start, rev) && request === detailRevision)
      error.value = message(e, '任务加载失败')
  }
}
async function submit() {
  if (submitLocked.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  error.value = ''
  const hasNewPhoto = !!personPhoto.localPath
  const subjectId = hasNewPhoto
    ? (subject.value?.status === 'succeeded' ? subject.value.subject_id : null)
    : defaultSubject.value?.subject_id
  if (!subjectId) {
    error.value = '请先上传并完成本人照片主体分析，或使用已绑定的默认主体'
    return
  }
  if (mode.value === 'outfit' && !selectedOutfit.value) {
    error.value = '请先选择一个已保存方案'
    return
  }
  if (mode.value !== 'outfit' && (selectedPieces.value.length < 1 || selectedPieces.value.length > 4)) {
    error.value = '请选择 1–4 件衣物'
    return
  }
  const input: TryOnInput = mode.value === 'outfit'
    ? { subject_id: subjectId, outfit_id: selectedOutfit.value.outfit.id, apply_as_default_subject: applyDefaultSubject.value }
    : { subject_id: subjectId, garment_ids: selectedPieces.value.map(piece => piece.id), apply_as_default_subject: applyDefaultSubject.value }
  busy.value = true
  generating.value = true
  try {
    const id = await createTryOnTask(input)
    if (!active(start, rev))
      return
    current.value = {
      task_id: id,
      status: 'pending',
      subject_id: subjectId,
      binding_status: 'none',
      outfit_id: input.outfit_id ?? null,
      result: null,
      error_code: null,
      error_message: null,
    }
    await openTask(id)
    if (active(start, rev)) {
      refreshHistory()
      void loadUsage()
    }
  }
  catch (e) {
    if (active(start, rev)) {
      error.value = message(e, '提交失败，请重试')
      const code = e && typeof e === 'object' && 'statusCode' in e && typeof e.statusCode === 'number'
        ? e.statusCode
        : e && typeof e === 'object' && 'code' in e && typeof e.code === 'number' ? e.code : 0
      if (![401, 403, 422, 429].includes(code)) {
        createUncertain.value = true
        uncertainHistoryChecked.value = false
        error.value += ' 请求可能已创建任务；请先检查下方历史，确认没有新任务后再显式重试。'
        void refreshHistory()
      }
      void loadUsage()
    }
  }
  finally {
    if (active(start, rev)) {
      busy.value = false
      generating.value = false
    }
  }
}
function clearPersonPhoto() {
  if (busy.value)
    return
  photoRevision++
  personPhoto.localPath = ''
  personPhoto.status = 'empty'
  personPhoto.error = ''
  personPhoto.progress = 0
  subject.value = null
  applyDefaultSubject.value = false
}
async function confirmReplaceDefault() {
  if (busy.value || !token.ensureValidSession())
    return
  const task = current.value
  if (task?.status !== 'succeeded' || task.binding_status !== 'replacement_pending' || !task.subject_id)
    return
  const start = session()
  const rev = revision
  const subjectId = task.subject_id
  const taskId = task.task_id
  const expectedDefaultSubjectId = defaultSubject.value?.subject_id ?? null
  busy.value = true
  try {
    const result = await setDefaultCustomerSubject(subjectId, expectedDefaultSubjectId)
    if (active(start, rev) && current.value?.task_id === taskId) {
      defaultSubject.value = result
      current.value.binding_status = 'bound'
      bindingPrompt.value = false
    }
  }
  catch (e) {
    if (active(start, rev))
      error.value = message(e, '更换默认主体失败')
  }
  finally {
    if (active(start, rev))
      busy.value = false
  }
}
async function declineReplaceDefault() {
  if (busy.value || !current.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const taskId = current.value.task_id
  busy.value = true
  try {
    await dismissTryOnBinding(taskId)
    if (active(start, rev) && current.value?.task_id === taskId) {
      current.value.binding_status = 'dismissed'
      bindingPrompt.value = false
    }
  }
  catch (e) {
    if (active(start, rev))
      error.value = message(e, '暂不更换失败，请重试')
  }
  finally {
    if (active(start, rev))
      busy.value = false
  }
}
function retryUncertainCreate() {
  if (!uncertainHistoryChecked.value)
    return
  const start = session()
  const rev = revision
  uni.showModal({
    title: '确认重新提交',
    content: '请先刷新并检查试穿历史。若之前的请求已创建任务，再次提交会产生重复任务。',
    success: (result) => {
      if (result.confirm && active(start, rev))
        createUncertain.value = uncertainHistoryChecked.value = false
    },
  })
}
function confirmDelete(task: TryOnTask) {
  const start = session()
  const rev = revision
  uni.showModal({
    title: '删除试穿任务',
    content: '确定删除该任务和结果？删除任务不保证删除上传原图，已分享的公开图片直链也可能仍可访问。',
    success: async (result) => {
      if (!result.confirm || !active(start, rev) || busy.value)
        return
      busy.value = true
      try {
        await deleteTryOnTask(task.task_id)
        if (!active(start, rev))
          return
        if (current.value?.task_id === task.task_id) {
          stopTaskPolling()
          bindingPrompt.value = false
        }
        detailRevision++
        if (current.value?.task_id === task.task_id)
          current.value = null
        refreshHistory()
        void loadUsage()
      }
      catch (e) {
        if (active(start, rev))
          error.value = message(e, '删除失败')
      }
      finally {
        if (active(start, rev))
          busy.value = false
      }
    },
  })
}
const resultUrl = computed(() => {
  try {
    return current.value?.result ? publicImageUrl(import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || '', current.value.result.image_ref) : ''
  }
  catch {
    return ''
  }
})
function previewResult() {
  if (resultUrl.value && !resultImageFailed.value)
    uni.previewImage({ urls: [resultUrl.value], current: resultUrl.value })
}
function statusText(status: TryOnTask['status']) {
  return { pending: '排队中', processing: '生成中', succeeded: '已完成', failed: '失败' }[status]
}
onLoad((query) => {
  void loadChoices()
  if (query?.outfit_id !== undefined) {
    const id = routeId(query.outfit_id)
    if (id)
      void selectOutfit(id)
    else
      choiceError.value = '方案编号无效'
  }
})
onShow(async () => {
  visible = true
  void loadUsage()
  void loadDefaultSubject()
  if (subject.value && (subject.value.status === 'pending' || subject.value.status === 'processing')) {
    const start = session()
    const rev = revision
    void pollSubject(subject.value.subject_id, start, rev, photoRevision)
  }
  if (current.value && (current.value.status === 'pending' || current.value.status === 'processing')) {
    stopTaskPolling()
    const start = session()
    const rev = revision
    const request = detailRevision
    void loadTask(current.value.task_id, start, rev, request)
  }
  else {
    if (!historyPage.value)
      await loadHistory()
    else
      await refreshHistory()
    if (!current.value && history.value[0])
      void openTask(history.value[0].task_id)
  }
})
onHide(() => {
  visible = false
  stopTaskPolling()
  stopSubjectPolling()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <text class="block text-[36rpx] font-semibold">本人虚拟试穿</text>
    <text class="mt-2 block text-[24rpx]">仅为视觉预览，不承诺尺码、合身度、面料质感或与实物一致；真实供应商效果尚待验收。</text>
    <text class="mt-2 block text-[24rpx] text-[#a14636]">{{ IMAGE_PRIVACY_NOTICE }} 删除任务不保证删除上传原图。</text>
    <text class="mt-2 block text-[24rpx]">任务及图片引用仅创建者可通过接口查看，但公开图片直链不受登录保护。</text>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">每日免费额度</text>
      <text v-if="usage" class="block">搭配方案与试穿合计：剩余 {{ usage.remaining }} / {{ usage.limit }} 次（以服务端为准）</text>
      <text v-else class="block">额度暂不可用，请刷新查看</text>
      <button size="mini" @click="loadUsage">
        刷新额度
      </button>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">选择方案或衣物（互斥）</text>
      <view class="mt-2 flex flex-wrap gap-2">
        <button size="mini" :disabled="busy" @click="switchMode('outfit')">
          {{ mode === 'outfit' ? '✓ ' : '' }}已存方案
        </button>
        <button size="mini" :disabled="busy" @click="switchMode('personal')">
          {{ mode === 'personal' ? '✓ ' : '' }}个人衣橱
        </button>
        <button size="mini" :disabled="busy" @click="switchMode('product')">
          {{ mode === 'product' ? '✓ ' : '' }}获准门店商品
        </button>
      </view>
      <text v-if="mode === 'outfit' && selectedOutfit" class="mt-2 block">已选：{{ selectedOutfit.outfit.title || `方案 ${selectedOutfit.outfit.id}` }}</text>
      <text v-if="mode !== 'outfit'" class="mt-2 block">已选 {{ selectedPieces.length }} / 4 件：{{ selectedPieces.map(item => item.category_label).join('、') }}</text>
      <view v-for="outfit in outfits" v-show="mode === 'outfit'" :key="outfit.id" class="border-b border-[#eee] py-3" @click="selectOutfit(outfit.id)">
        {{ selectedOutfit?.outfit.id === outfit.id ? '✓ ' : '' }}{{ outfit.title || `方案 ${outfit.id}` }}
      </view>
      <view v-for="item in choices" v-show="mode !== 'outfit'" :key="item.id" class="flex items-center gap-3 border-b border-[#eee] py-3" @click="togglePiece(item)">
        <view class="h-[80rpx] w-[80rpx]">
          <GarmentImage :path="item.image_ref" />
        </view>
        <text class="flex-1">{{ item.category_label }} · {{ item.color_label || '未填写颜色' }}{{ item.image_ref ? '' : '（缺图）' }}</text>
        <text>{{ selectedPieces.some(piece => piece.id === item.id) ? '✓' : '＋' }}</text>
      </view>
      <text v-if="choiceError" class="block text-[#b54747]">{{ choiceError }}</text>
      <text v-if="!choiceLoading && !outfits.length && !choices.length && !choiceError" class="block py-2">暂无可选项</text>
      <button v-if="choiceError || choicePage < choiceLast" size="mini" :disabled="choiceLoading" @click="loadChoices">
        {{ choiceLoading ? '加载中' : '加载更多 / 重试' }}
      </button>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">主动提供本人照片</text>
      <text class="block text-[24rpx]">选择本人照片后立即上传并分析；分析成功后自动创建试穿任务。</text>
      <text v-if="defaultSubject?.subject_id" class="mt-2 block text-[24rpx]">已绑定默认主体 #{{ defaultSubject.subject_id }}；不选择新照时可直接复用。</text>
      <text v-else class="mt-2 block text-[24rpx]">暂无默认主体；未选择应用为默认主体时，本次主体仅用于本次试穿。</text>
      <image v-if="personPhoto.localPath" class="mt-2 h-[300rpx] w-full" :src="personPhoto.localPath" mode="aspectFit" />
      <text v-if="personPhoto.error" class="block text-[#b54747]">{{ personPhoto.error }}</text>
      <view v-if="personPhoto.status === 'uploading'" class="mt-2 flex items-center gap-2" role="status">
        <view class="loading-spinner" aria-hidden="true" />
        <text>正在分析您的体型与主体特征</text>
      </view>
      <text v-if="personPhoto.status === 'succeeded'" class="block">本人照片主体分析已完成，可创建试穿任务</text>
      <text v-if="personPhoto.status === 'succeeded' && subject?.appearance_gender" class="block text-[24rpx]">照片外观候选：{{ subject.appearance_gender === 'male' ? '男' : subject.appearance_gender === 'female' ? '女' : '无法判断' }}</text>
      <view class="mt-2 flex flex-wrap gap-2">
        <button size="mini" :disabled="busy || personPhoto.status === 'uploading' || personPhoto.status === 'choosing'" @click="choosePersonPhoto">
          选择本人照片
        </button>
        <button v-if="personPhoto.status === 'failed' && subject" size="mini" @click="retryPersonSubject">
          重试主体分析
        </button>
        <button size="mini" :disabled="busy" @click="clearPersonPhoto">
          清除照片
        </button>
      </view>
      <button v-if="personPhoto.localPath" size="mini" :disabled="busy" @click="applyDefaultSubject = !applyDefaultSubject">
        {{ applyDefaultSubject ? '✓ 已应用为我的默认主体' : '应用为我的默认主体' }}
      </button>
    </view>
    <view v-if="bindingPrompt" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block">本次试穿成功，但新主体与当前默认主体不同。是否将新主体设为默认？</text>
      <view class="mt-2 flex gap-2">
        <button size="mini" type="primary" :disabled="busy" @click="confirmReplaceDefault">
          确认更换
        </button>
        <button size="mini" :disabled="busy" @click="declineReplaceDefault">
          暂不处理
        </button>
      </view>
    </view>
    <button class="mt-4" type="primary" :disabled="submitLocked" @click="submit">
      {{ busy ? '处理中' : '创建试穿任务' }}
    </button>
    <text v-if="generating" class="mt-2 block">正在为您生成专属试穿效果</text>
    <view v-if="createUncertain" class="mt-2 flex gap-2">
      <button size="mini" :disabled="historyLoading" @click="refreshHistory">
        刷新试穿历史核对
      </button>
      <button size="mini" :disabled="!uncertainHistoryChecked" @click="retryUncertainCreate">
        已检查历史，确认重新提交
      </button>
    </view>
    <text v-if="error" class="mt-3 block text-[#b54747]">{{ error }}</text>
    <view v-if="current" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">任务 #{{ current.task_id }} · {{ statusText(current.status) }}</text>
      <text v-if="current.status === 'failed'" class="block text-[#b54747]">{{ current.error_message || current.error_code || '生成失败' }}。可重新选择对象和本人照片后再次提交。</text>
      <template v-if="current.status === 'succeeded'">
        <text v-if="!resultUrl" class="block">公开图片地址未配置或配置无效，请联系管理员。</text>
        <text v-else-if="resultImageFailed" class="block">结果图片加载失败，请检查网络并刷新状态重试。</text>
        <image v-else class="mt-2 h-[600rpx] w-full" :src="resultUrl" mode="aspectFit" @click="previewResult" @error="resultImageFailed = true" />
      </template>
      <view class="mt-2 flex gap-2">
        <button size="mini" @click="openTask(current.task_id)">
          刷新状态
        </button>
        <button size="mini" :disabled="busy" @click="confirmDelete(current)">
          删除
        </button>
      </view>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">我的试穿历史</text>
      <view v-for="task in history" :key="task.task_id" class="flex items-center gap-2 border-b border-[#eee] py-2">
        <text class="flex-1" @click="openTask(task.task_id)">任务 #{{ task.task_id }} · {{ statusText(task.status) }} ›</text>
        <button size="mini" :disabled="busy" @click="confirmDelete(task)">
          删除
        </button>
      </view>
      <text v-if="!history.length && !historyLoading && !historyError" class="block">暂无历史</text>
      <text v-if="historyError" class="block text-[#b54747]">{{ historyError }}</text>
      <button v-if="historyError || historyPage < historyLast" size="mini" :disabled="historyLoading" @click="loadHistory">
        加载更多 / 重试
      </button>
    </view>
  </view>
</template>

<style scoped>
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
