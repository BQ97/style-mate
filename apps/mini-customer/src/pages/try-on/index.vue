<script setup lang="ts">
import type { OutfitDetail } from '@/api/outfit'
import type { CustomerSubject, DefaultCustomerSubject, TryOnInput, TryOnTask } from '@/api/try-on'
import { isPublicImagePath, publicImageUrl } from '@/api/customer-image'
import { getOutfit } from '@/api/outfit'
import { createTryOnTask, dismissTryOnBinding, getCustomerSubject, getDefaultCustomerSubject, getTryOnTask, listTryOnTasks, retryCustomerSubject, routeId, setDefaultCustomerSubject, uploadCustomerSubject } from '@/api/try-on'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { useOutfitTaskStore } from '@/store/outfit-task'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationBarTitleText: '本人虚拟试穿' } })

const token = useTokenStore()
const user = useUserStore()
const taskStore = useOutfitTaskStore()
const session = () => token.hasLogin ? token.validToken : ''
const outfitId = ref(0)
const detail = ref<OutfitDetail | null>(null)
const schemeImages = computed(() => detail.value?.items.map(item => item.item_snapshot.image_ref).filter((path): path is string => !!path) ?? [])
const history = ref<TryOnTask[]>([])
const current = ref<TryOnTask | null>(null)
const defaultSubject = ref<DefaultCustomerSubject | null>(null)
const subject = ref<CustomerSubject | null>(null)
const personPhoto = reactive({
  localPath: '',
  status: 'empty' as 'empty' | 'choosing' | 'uploading' | 'succeeded' | 'failed',
  error: '',
})
const bindingPrompt = ref(false)
const loading = ref(false)
const historyLoading = ref(false)
const taskLoading = ref(false)
const busy = ref(false)
const generating = ref(false)
const createUncertain = ref(false)
const uncertainHistoryChecked = ref(false)
const pageError = ref('')
const historyError = ref('')
const taskError = ref('')
const subjectError = ref('')
const resultImageFailed = ref(false)
let revision = 0
let historyRevision = 0
let taskRevision = 0
let subjectRevision = 0
let photoRevision = 0
let taskTimer: ReturnType<typeof setTimeout> | undefined
let subjectTimer: ReturnType<typeof setTimeout> | undefined
let visible = false

function message(error: unknown, fallback: string) {
  return error && typeof error === 'object' && 'message' in error && typeof error.message === 'string'
    ? error.message
    : fallback
}
async function refreshHistory() {
  historyRevision++
  history.value = []
  historyError.value = ''
  await loadHistory(session(), revision)
}
function active(start: string, rev: number) {
  return visible && !!start && session() === start && rev === revision
}
function photoRequestActive(start: string, photoRequest: number) {
  return !!start && session() === start && photoRequest === photoRevision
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
  stopTaskPolling()
  stopSubjectPolling()
  detail.value = null
  history.value = []
  current.value = null
  defaultSubject.value = null
  subject.value = null
  Object.assign(personPhoto, { localPath: '', status: 'empty', error: '' })
  bindingPrompt.value = false
  loading.value = false
  historyLoading.value = false
  taskLoading.value = false
  busy.value = false
  generating.value = false
  createUncertain.value = false
  uncertainHistoryChecked.value = false
  pageError.value = ''
  historyError.value = ''
  taskError.value = ''
  subjectError.value = ''
  resultImageFailed.value = false
}
watch(session, reset, { flush: 'sync' })

const submitLocked = computed(() => busy.value || createUncertain.value || loading.value || !detail.value
  || personPhoto.status === 'choosing' || personPhoto.status === 'uploading'
  || (!!personPhoto.localPath && personPhoto.status !== 'succeeded')
  || (!personPhoto.localPath && !defaultSubject.value?.subject_id))

const defaultSubjectUrl = computed(() => {
  if (!defaultSubject.value?.image_url)
    return ''
  try {
    return publicImageUrl(import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || '', defaultSubject.value.image_url)
  }
  catch {
    return ''
  }
})

const latestResultUrl = computed(() => {
  const tasks = [...history.value]
  if (current.value)
    tasks.unshift(current.value)
  const seen = new Set<number>()
  for (const task of tasks) {
    if (task.outfit_id !== outfitId.value || task.status !== 'succeeded' || !task.result || seen.has(task.task_id))
      continue
    seen.add(task.task_id)
    try {
      return publicImageUrl(import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || '', task.result.image_ref)
    }
    catch {
      // Invalid public image configuration is handled by the page state.
    }
  }
  return ''
})
watch(latestResultUrl, () => {
  resultImageFailed.value = false
})

async function loadOutfit(start: string, rev: number) {
  try {
    const result = await getOutfit(outfitId.value)
    if (!active(start, rev))
      return
    if (result.outfit.status !== 'saved' || result.items.length < 1 || result.items.length > 4
      || result.items.some(item => !isPublicImagePath(item.item_snapshot.image_ref))) {
      throw new Error('方案中没有可用的 1–4 件衣物图片')
    }
    detail.value = result
  }
  catch (error) {
    if (active(start, rev))
      pageError.value = message(error, '加载方案失败')
  }
}
async function loadDefaultSubject(start: string, rev: number) {
  try {
    const result = await getDefaultCustomerSubject()
    if (active(start, rev))
      defaultSubject.value = result
  }
  catch (error) {
    if (active(start, rev))
      pageError.value = message(error, '默认本人照片加载失败')
  }
}
async function loadHistory(start: string, rev: number) {
  if (historyLoading.value)
    return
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
  catch (error) {
    if (active(start, rev) && request === historyRevision)
      historyError.value = message(error, '试穿历史加载失败')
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
  bindingPrompt.value = task.status === 'succeeded' && task.binding_status === 'replacement_pending'
  if (task.status === 'succeeded' && task.binding_status === 'bound' && task.subject_id) {
    defaultSubject.value = {
      subject_id: task.subject_id,
      status: 'succeeded',
      image_url: subject.value?.subject_id === task.subject_id ? subject.value.image_url : defaultSubject.value?.image_url || null,
    }
  }
  if (task.status === 'pending' || task.status === 'processing')
    generating.value = true
  else
    generating.value = false
}
async function loadTask(id: number, start: string, rev: number) {
  stopTaskPolling()
  const request = taskRevision
  taskLoading.value = true
  taskError.value = ''
  try {
    const task = await getTryOnTask(id, outfitId.value)
    if (!active(start, rev) || request !== taskRevision)
      return
    handleTask(task)
    if (task.status === 'pending' || task.status === 'processing') {
      taskTimer = setTimeout(() => {
        taskTimer = undefined
        void loadTask(id, start, rev)
      }, 3000)
    }
  }
  catch (error) {
    if (active(start, rev) && request === taskRevision)
      taskError.value = message(error, '任务状态获取失败')
  }
  finally {
    if (active(start, rev) && request === taskRevision)
      taskLoading.value = false
  }
}
async function recoverTask(start: string, rev: number) {
  const storedTaskId = taskStore.tryOnTaskId
  if (storedTaskId && taskStore.tryOnOutfitId === outfitId.value) {
    try {
      const task = await getTryOnTask(storedTaskId, outfitId.value)
      if (!active(start, rev))
        return
      handleTask(task)
    }
    catch {
      if (active(start, rev)) {
        taskStore.setTryOnTaskId(0)
        taskStore.setTryOnOutfitId(0)
      }
    }
  }
  await loadHistory(start, rev)
  if (!active(start, rev))
    return
  if (!current.value && history.value[0])
    handleTask(history.value[0])
  if (current.value && (current.value.status === 'pending' || current.value.status === 'processing'))
    await loadTask(current.value.task_id, start, rev)
}
async function loadPage() {
  const rev = ++revision
  const start = session()
  if (!start) {
    pageError.value = '请先登录'
    return
  }
  if (!outfitId.value) {
    pageError.value = '方案编号无效'
    return
  }
  loading.value = true
  pageError.value = ''
  try {
    if (!user.userInfo)
      await user.fetchUserInfo()
    if (!active(start, rev))
      return
    await Promise.all([loadOutfit(start, rev), loadDefaultSubject(start, rev)])
    if (active(start, rev))
      await recoverTask(start, rev)
  }
  finally {
    if (active(start, rev))
      loading.value = false
  }
}

function choosePersonPhoto() {
  if (busy.value || personPhoto.status === 'choosing' || personPhoto.status === 'uploading' || !token.ensureValidSession())
    return
  const start = session()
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
function handleSubjectResult(result: CustomerSubject, start: string, photoRequest: number) {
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
    void pollSubject(result.subject_id, start, photoRequest)
  }
}
async function pollSubject(subjectId: number, start: string, photoRequest: number) {
  stopSubjectPolling()
  const request = subjectRevision
  if (!photoRequestActive(start, photoRequest) || subject.value?.subject_id !== subjectId)
    return
  try {
    const result = await getCustomerSubject(subjectId)
    if (!photoRequestActive(start, photoRequest) || request !== subjectRevision || subject.value?.subject_id !== subjectId)
      return
    if (result.status === 'pending' || result.status === 'processing') {
      subject.value = result
      subjectTimer = setTimeout(() => void pollSubject(subjectId, start, photoRequest), 2000)
      return
    }
    handleSubjectResult(result, start, photoRequest)
  }
  catch (error) {
    if (photoRequestActive(start, photoRequest) && request === subjectRevision) {
      personPhoto.status = 'failed'
      personPhoto.error = message(error, '本人照片分析查询失败，请重试')
    }
  }
}
async function uploadPersonPhoto() {
  if (!personPhoto.localPath || personPhoto.status === 'uploading' || !token.ensureValidSession())
    return
  const start = session()
  const photoRequest = photoRevision
  const filePath = personPhoto.localPath
  personPhoto.status = 'uploading'
  personPhoto.error = ''
  subjectError.value = ''
  try {
    const result = await uploadCustomerSubject(filePath)
    if (!photoRequestActive(start, photoRequest) || personPhoto.localPath !== filePath)
      return
    subject.value = result
    handleSubjectResult(result, start, photoRequest)
  }
  catch (error) {
    if (photoRequestActive(start, photoRequest) && personPhoto.localPath === filePath) {
      personPhoto.status = 'failed'
      personPhoto.error = message(error, '本人照片上传或分析失败')
    }
  }
}
async function retryPersonSubject() {
  if (!subject.value || !token.ensureValidSession())
    return
  const start = session()
  const photoRequest = photoRevision
  const subjectId = subject.value.subject_id
  personPhoto.status = 'uploading'
  try {
    const result = await retryCustomerSubject(subjectId)
    if (!photoRequestActive(start, photoRequest) || subject.value?.subject_id !== subjectId)
      return
    subject.value = result
    handleSubjectResult(result, start, photoRequest)
  }
  catch (error) {
    if (photoRequestActive(start, photoRequest) && subject.value?.subject_id === subjectId) {
      personPhoto.status = 'failed'
      personPhoto.error = message(error, '本人照片分析重试失败')
    }
  }
}
function clearPersonPhoto() {
  if (busy.value)
    return
  photoRevision++
  stopSubjectPolling()
  Object.assign(personPhoto, { localPath: '', status: 'empty', error: '' })
  subject.value = null
  subjectError.value = ''
}

async function submit() {
  if (submitLocked.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const subjectId = personPhoto.localPath
    ? (subject.value?.status === 'succeeded' ? subject.value.subject_id : null)
    : defaultSubject.value?.subject_id
  if (!subjectId) {
    subjectError.value = '请先上传并完成人本照片分析，或使用已绑定的默认本人照片'
    return
  }
  const input: TryOnInput = {
    subject_id: subjectId,
    outfit_id: outfitId.value,
    apply_as_default_subject: !defaultSubject.value?.subject_id,
  }
  busy.value = true
  generating.value = true
  taskError.value = ''
  try {
    const id = await createTryOnTask(input)
    if (!active(start, rev))
      return
    taskStore.setTryOnTaskId(id)
    taskStore.setTryOnOutfitId(outfitId.value)
    handleTask({
      task_id: id,
      status: 'pending',
      subject_id: subjectId,
      binding_status: 'none',
      outfit_id: outfitId.value,
      result: null,
      error_code: null,
      error_message: null,
    })
    await loadTask(id, start, rev)
    if (active(start, rev))
      await loadHistory(start, rev)
  }
  catch (error) {
    if (active(start, rev)) {
      taskError.value = message(error, '提交失败，请重试')
      const code = error && typeof error === 'object' && 'statusCode' in error && typeof error.statusCode === 'number'
        ? error.statusCode
        : 0
      if (![401, 403, 422, 429].includes(code)) {
        createUncertain.value = true
        uncertainHistoryChecked.value = false
        await loadHistory(start, rev)
        uncertainHistoryChecked.value = !historyError.value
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
async function confirmReplaceDefault() {
  if (busy.value || !current.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const task = current.value
  if (task.status !== 'succeeded' || task.binding_status !== 'replacement_pending' || !task.subject_id)
    return
  busy.value = true
  try {
    const result = await setDefaultCustomerSubject(task.subject_id, defaultSubject.value?.subject_id ?? null)
    if (active(start, rev) && current.value?.task_id === task.task_id) {
      defaultSubject.value = result
      current.value.binding_status = 'bound'
      bindingPrompt.value = false
    }
  }
  catch (error) {
    if (active(start, rev))
      taskError.value = message(error, '更换默认本人照片失败')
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
  catch (error) {
    if (active(start, rev))
      taskError.value = message(error, '暂不更换失败，请重试')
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
    content: '请先检查本方案试穿历史。若之前的请求已创建任务，再次提交会产生重复任务。',
    success(result) {
      if (result.confirm && active(start, rev)) {
        createUncertain.value = false
        uncertainHistoryChecked.value = false
        void submit()
      }
    },
  })
}
function previewResult() {
  if (latestResultUrl.value && !resultImageFailed.value)
    uni.previewImage({ urls: [latestResultUrl.value], current: latestResultUrl.value })
}
function previewPersonPhoto() {
  const url = personPhoto.status === 'succeeded' && personPhoto.localPath
    ? personPhoto.localPath
    : defaultSubjectUrl.value
  if (url)
    uni.previewImage({ urls: [url], current: url })
}
function statusText(status: TryOnTask['status']) {
  return { pending: '排队中', processing: '生成中', succeeded: '已完成', failed: '失败' }[status]
}

onLoad((query) => {
  const id = routeId(query?.outfit_id)
  outfitId.value = id ?? 0
  if (!id)
    pageError.value = '方案编号无效'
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
      <text class="block text-[36rpx] font-semibold">{{ detail.outfit.title || '搭配方案' }}</text>
      <text class="mt-2 block">{{ detail.outfit.description || '暂无方案说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="item in detail.items" :key="item.position" class="mr-2 inline-block h-[180rpx] w-[180rpx]">
          <GarmentImage :path="item.item_snapshot.image_ref" :preview-paths="schemeImages" />
        </view>
      </scroll-view>
    </view>

    <view v-if="detail" class="subject-card mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[32rpx] font-semibold">本人照片</text>
      <text v-if="defaultSubject?.subject_id" class="mt-2 block text-[24rpx] text-[#6b716b]">
        已绑定默认本人照片；不选新照片时可直接复用。
      </text>
      <text v-else class="mt-2 block text-[24rpx] text-[#6b716b]">
        暂无默认本人照片；首次试穿成功后将自动绑定本次照片。
      </text>

      <view
        v-if="personPhoto.status === 'choosing' || personPhoto.status === 'uploading'"
        class="subject-photo-loading mt-3 h-[300rpx] flex flex-col items-center justify-center rounded-[16rpx] bg-[#f7f7f3]"
        role="status"
      >
        <wd-loading type="wave" size="56" color="#4f6f52" />
        <text class="mt-2 text-[24rpx] text-[#6b716b]">
          {{ personPhoto.status === 'choosing' ? '正在选择本人照片' : '正在上传本人照片' }}
        </text>
      </view>
      <image v-else-if="personPhoto.status === 'succeeded' && personPhoto.localPath" class="subject-photo-preview mt-3 h-[300rpx] w-full rounded-[16rpx] bg-[#f7f7f3]" :src="personPhoto.localPath" mode="aspectFit" @click="previewPersonPhoto" />
      <image v-else-if="defaultSubjectUrl" class="subject-photo-preview mt-3 h-[300rpx] w-full rounded-[16rpx] bg-[#f7f7f3]" :src="defaultSubjectUrl" mode="aspectFit" @click="previewPersonPhoto" />

      <text v-if="personPhoto.error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ personPhoto.error }}</text>
      <text v-if="subjectError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ subjectError }}</text>

      <view class="mt-3 flex gap-2">
        <button
          class="flex-1" size="mini"
          :disabled="busy || personPhoto.status === 'uploading' || personPhoto.status === 'choosing'"
          @click="choosePersonPhoto"
        >
          选择本人照片
        </button>
        <button v-if="personPhoto.localPath" class="flex-1" size="mini" :disabled="busy" @click="clearPersonPhoto">
          清除照片
        </button>
      </view>
      <button
        v-if="personPhoto.status === 'failed' && subject" class="mt-2 w-full" size="mini"
        @click="retryPersonSubject"
      >
        重试本人照片分析
      </button>
    </view>

    <wd-button class="mt-4 w-full" type="primary" :disabled="submitLocked" @click="submit">
      {{ generating ? '处理中' : current?.status === 'failed' ? '重试试穿' : '一键试穿' }}
    </wd-button>

    <view v-if="bindingPrompt" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block">本次试穿成功，但新本人照片与当前默认本人照片不同。是否将新本人照片设为默认？</text>
      <view class="mt-2 flex gap-2">
        <button size="mini" type="primary" :disabled="busy" @click="confirmReplaceDefault">
          确认更换
        </button>
        <button size="mini" :disabled="busy" @click="declineReplaceDefault">
          暂不处理
        </button>
      </view>
    </view>

    <view v-if="createUncertain" class="mt-2 flex gap-2">
      <button size="mini" :disabled="historyLoading" @click="refreshHistory">
        刷新本方案历史核对
      </button>
      <button size="mini" :disabled="!uncertainHistoryChecked" @click="retryUncertainCreate">
        已检查历史，确认重新提交
      </button>
    </view>
    <text v-if="pageError" class="mt-3 block text-[#b54747]">{{ pageError }}</text>
    <text v-if="taskError" class="mt-3 block text-[#b54747]">{{ taskError }}</text>
    <text v-if="historyError" class="mt-3 block text-[#b54747]">{{ historyError }}</text>

    <view v-if="generating || latestResultUrl" class="mt-6 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">本方案真人试穿结果</text>
      <view
        v-if="generating"
        class="mt-3 h-[600rpx] flex flex-col items-center justify-center rounded-[18rpx] bg-[#e9ebe4]" role="status"
      >
        <wd-loading type="wave" size="56" color="#4f6f52" />
        <text class="mt-2 block">正在为本方案生成本人试穿效果</text>
      </view>
      <image v-else class="latest-result-image mt-2 h-[600rpx] w-full" :src="latestResultUrl" mode="aspectFit" @click="previewResult" @error="resultImageFailed = true" />
      <text v-if="resultImageFailed" class="block text-[#b54747]">结果图片加载失败，请刷新状态重试。</text>
    </view>
    <view v-if="current?.status === 'failed'" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[#b54747]">{{ current.error_message || current.error_code || '试穿生成失败' }}</text>
      <button size="mini" :disabled="submitLocked" @click="submit">
        重试试穿
      </button>
    </view>
  </view>
</template>
