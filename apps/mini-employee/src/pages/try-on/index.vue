<script setup lang="ts">
import type { Garment, OutfitRecord } from '@/api/outfit'
import type { TryOnTask } from '@/api/try-on'
import { fetchPrivateImage } from '@/api/images'
import { getOutfit, listOutfits, listStoreGarments } from '@/api/outfit'
import { deleteTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'
import { getOutfitSessionSnapshot, isSameOutfitSession } from '@/pages/outfit/session'
import { requireBusinessAccess } from '@/router/access'

definePage({ style: { navigationBarTitleText: '本人照片试穿' } })

const selectionMode = ref<'outfit' | 'garments'>('outfit')
const outfits = ref<OutfitRecord[]>([])
const garments = ref<Garment[]>([])
const selectedOutfit = ref<OutfitRecord | null>(null)
const selectedGarments = ref<Garment[]>([])
const imagePreview = ref('')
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
let timer: ReturnType<typeof setTimeout> | undefined
let attempts = 0
let requestedTaskId: number | null = null

const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})

function stopPolling() {
  if (timer)
    clearTimeout(timer)
  timer = undefined
  taskRequest++
  taskLoading.value = false
}

function clearState() {
  generation++
  selectionRequest++
  historyRequest++
  previewRequest++
  stopPolling()
  outfits.value = []
  garments.value = []
  selectedOutfit.value = null
  selectedGarments.value = []
  imagePreview.value = ''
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
  selectionMode.value = mode
  selectedOutfit.value = null
  selectedGarments.value = []
  imagePreview.value = ''
  previewRequest++
  void loadSelection()
}

async function selectOutfit(item: OutfitRecord) {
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
  stopPolling()
  task.value = null
  taskError.value = ''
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
        <text v-for="item in garments" :key="item.id" class="item" @click="toggleGarment(item)">{{ selectedGarments.some(entry => entry.id === item.id) ? '✓ ' : '' }}{{ item.category || '衣物' }} · {{ item.color || '颜色未填写' }} (#{{ item.id }}){{ item.image_ref ? '' : ' · 缺少原图' }}</text>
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
      <text class="privacy-note">服务端尚无明确的人像及结果保留期限、自动清理与未关联上传清理规则，供应商数据处理规则亦未确认。照片上传、授权和创建暂不开放。</text>
      <text class="card-note">供应商效果尚未验证，生成图只能作为概念性预览，不保证身份、衣物还原、尺码、合身度或面料效果。</text>
      <wd-button class="card-action" type="primary" disabled>
        开始试穿（暂不可用）
      </wd-button>
    </view>

    <view class="card">
      <text class="card-title">本人发起的任务</text>
      <text class="card-note">仅显示当前员工在当前门店发起的任务。结果图片暂不开放；可删除已有任务。</text>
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
        <text v-if="task?.status === 'failed'" class="privacy-note">{{ task.error_message || `任务失败（${task.error_code || '未知错误'}）` }}。当前无法重新创建。</text>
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
