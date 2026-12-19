<script setup lang="ts">
import type { Garment } from '@/api/outfit'
import type { SavedDetail } from '@/api/saved-outfits'
import type { SubjectPhotoUpload } from '@/api/images'
import type { TryOnInput, TryOnTask } from '@/api/try-on'
import { fetchPrivateImage, getSubjectPhoto, retrySubjectPhoto, uploadSubjectPhoto } from '@/api/images'
import { listStoreGarments } from '@/api/outfit'
import { savedOutfit } from '@/api/saved-outfits'
import { createTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'
import { requireBusinessAccess } from '@/router/access'
import GarmentImage from '@/components/GarmentImage.vue'
import { outfitError } from '@/pages/outfit/errors'
import {
  clearOutfitTryOnRecovery,
  getOutfitSessionSnapshot,
  readOutfitTryOnRecovery,
  writeOutfitTryOnRecovery,
} from '@/pages/outfit/session'

definePage({ style: { navigationBarTitleText: '本人虚拟试穿', navigationBarBackgroundColor: '#f1f1f1' } })

const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})
const mode = ref<'outfit' | 'garments'>('outfit')
const outfitId = ref(0)
const detail = ref<SavedDetail | null>(null)
const schemeImages = computed(() => detail.value?.items.map(item => item.item_snapshot.image_ref).filter((path): path is string => !!path) ?? [])
const garments = ref<Garment[]>([])
const selectedGarments = ref<Garment[]>([])
const garmentPage = ref(1)
const garmentLastPage = ref(1)
const garmentLoading = ref(false)
const garmentError = ref('')
const personPhoto = reactive({
  localPath: '',
  status: 'empty' as 'empty' | 'choosing' | 'uploading' | 'succeeded' | 'failed',
  error: '',
})
const subject = ref<SubjectPhotoUpload | null>(null)
const history = ref<TryOnTask[]>([])
const current = ref<TryOnTask | null>(null)
const resultImage = ref('')
const resultImageError = ref('')
const resultImageFailed = ref(false)
const loading = ref(false)
const busy = ref(false)
const generating = ref(false)
const createUncertain = ref(false)
const uncertainHistoryChecked = ref(false)
const historyLoading = ref(false)
const pageError = ref('')
const historyError = ref('')
const taskError = ref('')
const subjectError = ref('')
const MAX_SUBJECT_POLLS = 30
let revision = 0
let historyRevision = 0
let taskRevision = 0
let subjectRevision = 0
let photoRevision = 0
let subjectPollCount = 0
let resultRequest = 0
let taskTimer: ReturnType<typeof setTimeout> | undefined
let subjectTimer: ReturnType<typeof setTimeout> | undefined
let visible = false

function message(error: unknown, fallback: string) {
  return outfitError(error, fallback)
}

function routeId(value: unknown): number | null {
  if (typeof value !== 'string' || !/^[1-9]\d*$/.test(value))
    return null
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
}

function active(start: string, rev: number) {
  return visible && !!start && sessionKey.value === start && rev === revision
}

function photoRequestActive(start: string, photoRequest: number) {
  return !!start && sessionKey.value === start && photoRequest === photoRevision
}

function stopTaskPolling() {
  taskRevision++
  if (taskTimer)
    clearTimeout(taskTimer)
  taskTimer = undefined
}

function stopSubjectPolling() {
  subjectRevision++
  if (subjectTimer)
    clearTimeout(subjectTimer)
  subjectTimer = undefined
}

function reset() {
  revision++
  historyRevision++
  photoRevision++
  taskRevision++
  subjectRevision++
  subjectPollCount = 0
  stopTaskPolling()
  stopSubjectPolling()
  detail.value = null
  garments.value = []
  selectedGarments.value = []
  garmentPage.value = 1
  garmentLastPage.value = 1
  garmentLoading.value = false
  garmentError.value = ''
  history.value = []
  current.value = null
  subject.value = null
  Object.assign(personPhoto, { localPath: '', status: 'empty', error: '' })
  resultImage.value = ''
  resultImageError.value = ''
  resultImageFailed.value = false
  loading.value = false
  busy.value = false
  generating.value = false
  createUncertain.value = false
  uncertainHistoryChecked.value = false
  historyLoading.value = false
  pageError.value = ''
  historyError.value = ''
  taskError.value = ''
  subjectError.value = ''
}

watch(sessionKey, reset, { flush: 'sync' })

function taskMatchesScope(task: TryOnTask) {
  if (mode.value === 'outfit')
    return task.outfit_id === outfitId.value
  return current.value?.task_id === task.task_id || task.outfit_id === null
}

const latestResultRef = computed(() => {
  const tasks = [...history.value]
  if (current.value)
    tasks.unshift(current.value)
  const seen = new Set<number>()
  for (const task of tasks) {
    if (!taskMatchesScope(task) || task.status !== 'succeeded' || !task.result || seen.has(task.task_id))
      continue
    seen.add(task.task_id)
    return task.result.image_ref
  }
  return ''
})

watch(latestResultRef, async (ref) => {
  resultImageError.value = ''
  resultImageFailed.value = false
  const request = ++resultRequest
  if (!ref) {
    resultImage.value = ''
    return
  }
  try {
    const url = await fetchPrivateImage(ref)
    if (request === resultRequest)
      resultImage.value = url
  }
  catch (e) {
    if (request === resultRequest) {
      resultImage.value = ''
      resultImageError.value = message(e, '试穿结果图片读取失败。')
    }
  }
})

const subjectBusy = computed(() =>
  personPhoto.status === 'choosing'
  || personPhoto.status === 'uploading'
  || subject.value?.status === 'pending'
  || subject.value?.status === 'processing',
)
const submitLocked = computed(() =>
  busy.value
  || createUncertain.value
  || loading.value
  || garmentLoading.value
  || subjectBusy.value
  || !personPhoto.localPath
  || personPhoto.status !== 'succeeded'
  || subject.value?.status !== 'succeeded'
  || !subject.value?.subject_id
  || (mode.value === 'outfit' ? !detail.value : selectedGarments.value.length < 1 || selectedGarments.value.some(item => !item.image_ref)),
)

async function loadOutfit(start: string, rev: number) {
  try {
    const result = await savedOutfit(outfitId.value)
    if (!active(start, rev))
      return
    if (result.items.length < 1 || result.items.length > 4
      || result.items.some(item => !item.item_snapshot.image_ref)) {
      throw new Error('方案中没有可用的 1–4 件衣物图片')
    }
    detail.value = result
  }
  catch (e) {
    if (active(start, rev))
      pageError.value = message(e, '加载方案失败')
  }
}

async function loadGarments(start: string, rev: number, page = 1, append = false) {
  if (garmentLoading.value)
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope)
    return
  garmentLoading.value = true
  garmentError.value = ''
  try {
    const result = await listStoreGarments({ current_page: page, per_page: 20 })
    if (!active(start, rev))
      return
    const rows = result.data.filter(item => item.store_id === scope.storeId && !!item.image_ref)
    garments.value = append ? [...garments.value, ...rows] : rows
    garmentPage.value = result.current_page
    garmentLastPage.value = result.last_page
  }
  catch (e) {
    if (active(start, rev))
      garmentError.value = message(e, '门店衣物加载失败，请重试')
  }
  finally {
    if (active(start, rev))
      garmentLoading.value = false
  }
}

function loadGarmentPage(page: number) {
  const start = sessionKey.value
  const rev = revision
  if (!start || page < 1 || page > garmentLastPage.value)
    return
  void loadGarments(start, rev, page, page > 1)
}

function toggleGarment(item: Garment) {
  if (busy.value || generating.value)
    return
  const scope = getOutfitSessionSnapshot()
  if (!scope || item.store_id !== scope.storeId)
    return
  garmentError.value = ''
  if (selectedGarments.value.some(entry => entry.id === item.id)) {
    selectedGarments.value = selectedGarments.value.filter(entry => entry.id !== item.id)
    return
  }
  if (!item.image_ref) {
    garmentError.value = '此衣物没有原图，请先补图。'
    return
  }
  if (selectedGarments.value.length >= 4) {
    garmentError.value = '一次最多选择 4 件衣物。'
    return
  }
  selectedGarments.value = [...selectedGarments.value, item]
}

async function loadHistory(start: string, rev: number) {
  if (mode.value !== 'outfit') {
    history.value = current.value ? [current.value] : []
    historyError.value = ''
    return
  }
  const request = ++historyRevision
  historyLoading.value = true
  historyError.value = ''
  const items: TryOnTask[] = []
  try {
    let page = 1
    let last = 1
    do {
      const result = await listTryOnTasks(page, outfitId.value)
      if (!active(start, rev) || request !== historyRevision)
        return
      items.push(...result.data.filter(task => task.outfit_id === outfitId.value))
      last = result.lastPage
      page++
    } while (page <= last)
    if (active(start, rev) && request === historyRevision)
      history.value = items.sort((a, b) => b.task_id - a.task_id)
  }
  catch (e) {
    if (active(start, rev) && request === historyRevision)
      historyError.value = message(e, '试穿历史加载失败')
  }
  finally {
    if (active(start, rev) && request === historyRevision)
      historyLoading.value = false
  }
}

function handleTask(task: TryOnTask) {
  current.value = task
  history.value = [task, ...history.value.filter(item => item.task_id !== task.task_id)]
    .sort((a, b) => b.task_id - a.task_id)
  if (task.status === 'pending' || task.status === 'processing')
    generating.value = true
  else
    generating.value = false
}

async function loadTask(id: number, start: string, rev: number) {
  stopTaskPolling()
  const request = taskRevision
  taskError.value = ''
  try {
    const task = await getTryOnTask(id, mode.value === 'outfit' ? outfitId.value : undefined)
    if (!active(start, rev) || request !== taskRevision || !taskMatchesScope(task))
      return
    handleTask(task)
    if (task.status === 'pending' || task.status === 'processing') {
      taskTimer = setTimeout(() => {
        taskTimer = undefined
        void loadTask(id, start, rev)
      }, 3000)
    }
  }
  catch (e) {
    if (active(start, rev) && request === taskRevision)
      taskError.value = message(e, '任务状态获取失败')
  }
}

async function recoverTask(scope: NonNullable<ReturnType<typeof getOutfitSessionSnapshot>>, start: string, rev: number) {
  const storedTaskId = readOutfitTryOnRecovery(scope, outfitId.value)
  if (storedTaskId) {
    try {
      const task = await getTryOnTask(storedTaskId, mode.value === 'outfit' ? outfitId.value : undefined)
      if (!active(start, rev))
        return
      if (taskMatchesScope(task) || mode.value === 'garments')
        handleTask(task)
      else
        clearOutfitTryOnRecovery(scope, outfitId.value)
    }
    catch {
      if (active(start, rev))
        clearOutfitTryOnRecovery(scope, outfitId.value)
    }
  }
  await loadHistory(start, rev)
  if (!active(start, rev))
    return
  if (mode.value === 'outfit' && !current.value && history.value[0])
    handleTask(history.value[0])
  if (mode.value === 'garments' && current.value?.outfit_id !== null) {
    current.value = null
    history.value = []
  }
  if (current.value && (current.value.status === 'pending' || current.value.status === 'processing'))
    await loadTask(current.value.task_id, start, rev)
}

async function loadPage() {
  const rev = ++revision
  const start = sessionKey.value
  pageError.value = ''
  if (!start) {
    pageError.value = '请先登录'
    return
  }
  if (mode.value === 'outfit' && !outfitId.value) {
    pageError.value = '方案编号无效'
    return
  }
  if (!requireBusinessAccess())
    return
  loading.value = true
  try {
    if (mode.value === 'outfit')
      await loadOutfit(start, rev)
    else
      await loadGarments(start, rev, 1)
    if (!active(start, rev))
      return
    if (mode.value === 'outfit' && !detail.value)
      return
    const scope = getOutfitSessionSnapshot()
    if (scope)
      await recoverTask(scope, start, rev)
    if (active(start, rev) && personPhoto.localPath && personPhoto.status === 'uploading'
      && subject.value && (subject.value.status === 'pending' || subject.value.status === 'processing')) {
      void pollSubject(subject.value.subject_id, start, photoRevision)
    }
  }
  finally {
    if (active(start, rev))
      loading.value = false
  }
}

function choosePersonPhoto() {
  if (busy.value || personPhoto.status === 'choosing' || personPhoto.status === 'uploading' || !requireBusinessAccess())
    return
  const start = sessionKey.value
  const photoRequest = ++photoRevision
  personPhoto.status = 'choosing'
  personPhoto.error = ''
  subjectError.value = ''
  uni.chooseMedia({
    count: 1,
    mediaType: ['image'],
    sizeType: ['compressed'],
    success(result) {
      if (!photoRequestActive(start, photoRequest))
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
      subjectPollCount = 0
      void uploadPersonPhoto()
    },
    fail() {
      if (photoRequestActive(start, photoRequest)) {
        personPhoto.status = 'failed'
        personPhoto.error = '未能选择本人照片，请重试'
      }
    },
  })
}

function handleSubjectResult(result: SubjectPhotoUpload, start: string, photoRequest: number) {
  if (!photoRequestActive(start, photoRequest) || subject.value?.subject_id !== result.subject_id)
    return
  subject.value = result
  if (result.status === 'succeeded') {
    personPhoto.status = 'succeeded'
    personPhoto.error = ''
    subjectError.value = ''
  }
  else if (result.status === 'failed') {
    personPhoto.status = 'failed'
    personPhoto.error = result.error_message || '本人照片分析失败，可重试'
  }
  else {
    personPhoto.status = 'uploading'
    if (visible)
      void pollSubject(result.subject_id, start, photoRequest)
  }
}

async function pollSubject(subjectId: number, start: string, photoRequest: number) {
  stopSubjectPolling()
  const request = subjectRevision
  if (!visible || !photoRequestActive(start, photoRequest) || subject.value?.subject_id !== subjectId)
    return
  try {
    const result = await getSubjectPhoto(subjectId)
    if (!visible || !photoRequestActive(start, photoRequest) || request !== subjectRevision || subject.value?.subject_id !== subjectId)
      return
    if (result.status === 'pending' || result.status === 'processing') {
      subject.value = result
      subjectPollCount += 1
      if (subjectPollCount >= MAX_SUBJECT_POLLS) {
        stopSubjectPolling()
        personPhoto.status = 'failed'
        personPhoto.error = '主体分析超时，请重试'
        return
      }
      subjectTimer = setTimeout(() => void pollSubject(subjectId, start, photoRequest), 2000)
      return
    }
    handleSubjectResult(result, start, photoRequest)
  }
  catch (e) {
    if (photoRequestActive(start, photoRequest) && request === subjectRevision) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '本人照片分析查询失败，请重试')
    }
  }
}

async function uploadPersonPhoto() {
  if (!personPhoto.localPath || personPhoto.status === 'uploading' || !sessionKey.value)
    return
  const start = sessionKey.value
  const photoRequest = photoRevision
  const filePath = personPhoto.localPath
  subjectPollCount = 0
  personPhoto.status = 'uploading'
  personPhoto.error = ''
  subjectError.value = ''
  try {
    const result = await uploadSubjectPhoto(filePath)
    if (!photoRequestActive(start, photoRequest) || personPhoto.localPath !== filePath)
      return
    subject.value = result
    handleSubjectResult(result, start, photoRequest)
  }
  catch (e) {
    if (photoRequestActive(start, photoRequest) && personPhoto.localPath === filePath) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '本人照片上传或分析失败')
    }
  }
}

async function retryPersonSubject() {
  if (busy.value || personPhoto.status === 'uploading' || !sessionKey.value)
    return
  if (!subject.value) {
    if (personPhoto.localPath)
      await uploadPersonPhoto()
    return
  }
  const start = sessionKey.value
  const photoRequest = photoRevision
  const subjectId = subject.value.subject_id
  subjectPollCount = 0
  personPhoto.status = 'uploading'
  personPhoto.error = ''
  if (subject.value.status === 'pending' || subject.value.status === 'processing') {
    void pollSubject(subjectId, start, photoRequest)
    return
  }
  try {
    const result = await retrySubjectPhoto(subjectId)
    if (!photoRequestActive(start, photoRequest) || subject.value?.subject_id !== subjectId)
      return
    subject.value = result
    handleSubjectResult(result, start, photoRequest)
  }
  catch (e) {
    if (photoRequestActive(start, photoRequest) && subject.value?.subject_id === subjectId) {
      personPhoto.status = 'failed'
      personPhoto.error = message(e, '本人照片分析重试失败')
    }
  }
}

function clearPersonPhoto() {
  if (busy.value)
    return
  photoRevision++
  subjectPollCount = 0
  stopSubjectPolling()
  Object.assign(personPhoto, { localPath: '', status: 'empty', error: '' })
  subject.value = null
  subjectError.value = ''
}

function networkUncertain(e: unknown) {
  const code = e as { code?: number, statusCode?: number }
  return ![401, 403, 404, 422, 429].includes(code?.code || code?.statusCode || 0)
}

async function submit() {
  if (submitLocked.value || !requireBusinessAccess())
    return
  const start = sessionKey.value
  const rev = revision
  const scope = getOutfitSessionSnapshot()
  const subjectId = subject.value?.status === 'succeeded' ? subject.value.subject_id : null
  if (!scope || !subjectId) {
    subjectError.value = '请先上传并完成本人照片分析'
    return
  }
  const input: TryOnInput = mode.value === 'outfit'
    ? { subject_id: subjectId, outfit_id: outfitId.value }
    : { subject_id: subjectId, garment_ids: selectedGarments.value.map(item => item.id) }
  busy.value = true
  generating.value = true
  taskError.value = ''
  try {
    const id = await createTryOnTask(input)
    if (!active(start, rev))
      return
    writeOutfitTryOnRecovery(scope, outfitId.value, id)
    handleTask({
      task_id: id,
      status: 'pending',
      is_simulated: false,
      subject_id: subjectId,
      binding_status: 'not_applicable',
      outfit_id: mode.value === 'outfit' ? outfitId.value : null,
      result: null,
      error_code: null,
      error_message: null,
    })
    await loadTask(id, start, rev)
    if (active(start, rev))
      await loadHistory(start, rev)
  }
  catch (e) {
    if (active(start, rev)) {
      taskError.value = message(e, '提交失败，请重试')
      if (networkUncertain(e)) {
        createUncertain.value = true
        uncertainHistoryChecked.value = false
        if (mode.value === 'outfit') {
          await loadHistory(start, rev)
          uncertainHistoryChecked.value = !historyError.value
        }
      }
    }
  }
  finally {
    if (active(start, rev)) {
      busy.value = false
      generating.value = current.value?.status === 'pending' || current.value?.status === 'processing'
    }
  }
}

function retryUncertainCreate() {
  if (!uncertainHistoryChecked.value)
    return
  const start = sessionKey.value
  const rev = revision
  uni.showModal({
    title: '确认重新提交',
    content: '请先检查本方案已有试穿结果。若之前的请求已创建任务，再次提交会产生重复任务。',
    success(result) {
      if (result.confirm && active(start, rev)) {
        createUncertain.value = false
        uncertainHistoryChecked.value = false
        void submit()
      }
    },
  })
}

function refreshHistory() {
  const start = sessionKey.value
  const rev = revision
  if (!start)
    return
  void loadHistory(start, rev).then(() => {
    if (active(start, rev))
      uncertainHistoryChecked.value = !historyError.value
  })
}

function previewResult() {
  if (!resultImage.value || resultImageFailed.value)
    return
  uni.previewImage({ urls: [resultImage.value], current: resultImage.value })
}

function previewPersonPhoto() {
  if (!personPhoto.localPath)
    return
  uni.previewImage({ urls: [personPhoto.localPath], current: personPhoto.localPath })
}

onLoad((query) => {
  if (query?.outfit_id !== undefined) {
    mode.value = 'outfit'
    const id = routeId(query.outfit_id)
    outfitId.value = id ?? 0
    if (!id)
      pageError.value = '方案编号无效'
  }
  else {
    mode.value = 'garments'
    outfitId.value = 0
  }
})

onShow(() => {
  visible = true
  void loadPage()
})

onHide(() => {
  visible = false
  revision++
  stopTaskPolling()
  stopSubjectPolling()
  busy.value = false
  generating.value = false
})

onUnload(reset)
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <text class="block text-[36rpx] font-semibold">本人虚拟试穿</text>
    <text class="mt-2 block text-[24rpx]">仅为视觉预览，不承诺尺码、合身度、面料质感或与实物一致。</text>

    <view v-if="detail" class="scheme-card mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[36rpx] font-semibold">{{ detail.outfit.summary || detail.outfit.title || '搭配方案' }}</text>
      <text class="mt-2 block">{{ detail.outfit.description || '暂无方案说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="item in detail.items" :key="item.position" class="mr-2 inline-block h-[180rpx] w-[180rpx]">
          <GarmentImage :path="item.item_snapshot.image_ref" :preview-paths="schemeImages" />
        </view>
      </scroll-view>
    </view>

    <view v-if="mode === 'garments'" class="garment-card mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[30rpx] font-semibold">选择试穿衣物（1–4 件）</text>
      <text class="mt-2 block text-[24rpx] text-[#68756a]">仅可使用当前门店衣橱中有原图的衣物。</text>
      <text v-if="garmentLoading" class="mt-2 block text-[24rpx] text-[#68756a]">正在读取门店衣物…</text>
      <text v-if="garmentError" class="mt-2 block text-[24rpx] text-[#b54747]">{{ garmentError }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="item in garments" :key="item.id" class="mr-3 inline-block w-[180rpx]" @click="toggleGarment(item)">
          <view class="select-garment relative h-[180rpx] w-[180rpx]">
            <GarmentImage :path="item.image_ref" preview-disabled />
            <text v-if="selectedGarments.some(entry => entry.id === item.id)" class="absolute right-1 top-1 text-[24rpx] text-[#4f6f52]">✓</text>
          </view>
          <text class="mt-1 block text-[23rpx]">{{ item.category_label || item.category || '衣物' }} · {{ item.color_label || '未填写颜色' }}</text>
        </view>
      </scroll-view>
      <text v-if="!garmentLoading && !garmentError && !garments.length" class="mt-2 block text-[24rpx] text-[#68756a]">当前门店暂无可试穿衣物。</text>
      <view class="mt-3 flex items-center gap-2">
        <wd-button size="small" variant="plain" :disabled="garmentLoading || garmentPage <= 1" @click="loadGarmentPage(garmentPage - 1)">
          上一页
        </wd-button>
        <text class="text-[24rpx]">{{ garmentPage }} / {{ garmentLastPage }}</text>
        <wd-button size="small" variant="plain" :disabled="garmentLoading || garmentPage >= garmentLastPage" @click="loadGarmentPage(garmentPage + 1)">
          下一页
        </wd-button>
        <text class="text-[24rpx] text-[#68756a]">已选 {{ selectedGarments.length }} / 4 件</text>
      </view>
    </view>

    <view v-if="mode === 'outfit' ? !!detail : true" class="subject-card mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[32rpx] font-semibold">本人照片</text>
      <text class="mt-2 block text-[24rpx] text-[#6b716b]">
        请上传本次顾客本人照片，分析成功后再点击一键试穿。
      </text>
      <text class="mt-2 block text-[22rpx] text-[#6b716b]">
        仅可在顾客主动提供本人照片并明确授权后使用。照片和生成图保存在公开存储，持有图片直链的人无需登录即可访问。
      </text>

      <view
        v-if="personPhoto.status === 'choosing' || personPhoto.status === 'uploading'"
        class="subject-photo-loading mt-3 h-[300rpx] flex flex-col items-center justify-center rounded-[16rpx] bg-[#f7f7f3]"
        role="status"
      >
        <wd-loading type="wave" size="56" color="#4f6f52" />
        <text class="mt-2 text-[24rpx] text-[#6b716b]">
          {{ personPhoto.status === 'choosing' ? '正在选择本人照片' : '正在分析您的体型与主体特征' }}
        </text>
      </view>
      <image v-else-if="personPhoto.status === 'succeeded' && personPhoto.localPath" class="subject-photo-preview mt-3 h-[300rpx] w-full rounded-[16rpx] bg-[#f7f7f3]" :src="personPhoto.localPath" mode="aspectFit" @click="previewPersonPhoto" />

      <text v-if="personPhoto.error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ personPhoto.error }}</text>
      <text v-if="subjectError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ subjectError }}</text>

      <view class="mt-3 flex gap-2">
        <wd-button size="small" plain :disabled="busy || personPhoto.status === 'uploading' || personPhoto.status === 'choosing'" @click="choosePersonPhoto">
          选择本人照片
        </wd-button>
        <wd-button v-if="personPhoto.localPath" size="small" plain :disabled="busy" @click="clearPersonPhoto">
          清除照片
        </wd-button>
      </view>
      <wd-button
        v-if="personPhoto.status === 'failed' && (subject || personPhoto.localPath)" class="mt-2 w-full" size="small" plain
        @click="retryPersonSubject"
      >
        重试本人照片分析
      </wd-button>
    </view>

    <wd-button class="mt-4 w-full" type="primary" :disabled="submitLocked" @click="submit">
      {{ generating ? '处理中' : current?.status === 'failed' ? '重试试穿' : '一键试穿' }}
    </wd-button>

    <view v-if="createUncertain" class="mt-3 rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#b54747]">网络状态不确定，本次试穿可能已创建。请先核对本方案已有任务，避免重复提交。</text>
      <view class="mt-2 flex gap-2">
        <wd-button v-if="mode === 'outfit'" size="small" plain :disabled="historyLoading" @click="refreshHistory">
          刷新本方案结果核对
        </wd-button>
        <wd-button size="small" plain :disabled="!uncertainHistoryChecked" @click="retryUncertainCreate">
          已检查，确认重新提交
        </wd-button>
      </view>
    </view>
    <text v-if="pageError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ pageError }}</text>
    <text v-if="taskError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ taskError }}</text>
    <text v-if="historyError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ historyError }}</text>

    <view v-if="generating || resultImage || resultImageError" class="mt-6 rounded-[18rpx] bg-white p-4">
      <text class="block text-[29rpx] font-semibold">{{ mode === 'outfit' ? '本方案真人试穿结果' : '本次真人试穿结果' }}</text>
      <view
        v-if="generating"
        class="mt-3 h-[600rpx] flex flex-col items-center justify-center rounded-[18rpx] bg-[#e9ebe4]" role="status"
      >
        <wd-loading type="wave" size="56" color="#4f6f52" />
        <text class="mt-2 block">正在为您生成专属试穿效果</text>
      </view>
      <image v-else-if="resultImage" class="latest-result-image mt-2 h-[600rpx] w-full" :src="resultImage" mode="aspectFit" @click="previewResult" @error="resultImageFailed = true" />
      <text v-if="resultImageError" class="block text-[24rpx] text-[#b54747]">{{ resultImageError }}</text>
      <text v-if="resultImageFailed" class="block text-[24rpx] text-[#b54747]">结果图片加载失败，请刷新状态重试。</text>
    </view>
    <view v-if="current?.status === 'failed'" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#b54747]">{{ current.error_message || current.error_code || '试穿生成失败' }}</text>
      <wd-button class="mt-2" size="small" plain :disabled="submitLocked" @click="submit">
        重试试穿
      </wd-button>
    </view>
  </view>
</template>
