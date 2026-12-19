<script setup lang="ts">
import type { ServiceDetail } from '@/api/outfit'
import type { RenderTask, SavedDetail } from '@/api/saved-outfits'
import { createServiceClaimLink, getServiceDetail, revokeServiceClaimLink } from '@/api/service'
import { createMannequinRender, mannequinRender, savedOutfit } from '@/api/saved-outfits'
import { requireBusinessAccess } from '@/router/access'
import GarmentImage from '@/components/GarmentImage.vue'
import MannequinImage from './components/MannequinImage.vue'
import { outfitError } from './errors'
import { readTask } from './saved-state'
import {
  getOutfitSessionSnapshot,
  writeMannequinTaskRecovery,
} from './session'

definePage({ style: { navigationBarTitleText: '假人穿搭', navigationBarBackgroundColor: '#f1f1f1' } })

const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})
const detail = ref<SavedDetail | null>(null)
const task = ref<RenderTask | null>(null)
const taskId = ref(0)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const taskError = ref('')
const storageError = ref('')
const service = ref<ServiceDetail | null>(null)
const claimUrl = ref('')
const serviceError = ref('')
const sharing = ref(false)
const schemeImages = computed(() => detail.value?.items.map(item => item.item_snapshot.image_ref).filter((path): path is string => !!path) ?? [])
const mannequinImage = computed(() => detail.value?.outfit.mannequin_image_ref || '')
const generating = computed(() =>
  busy.value
  || task.value?.status === 'pending'
  || task.value?.status === 'processing'
  || (!!taskId.value && !task.value && !taskError.value),
)
let id = 0
let revision = 0
let taskRequest = 0
let shareGeneration = 0
let timer: ReturnType<typeof setTimeout> | undefined
let visible = false

function stop() {
  if (timer)
    clearTimeout(timer)
  timer = undefined
}

function clearShare() {
  shareGeneration++
  claimUrl.value = ''
  service.value = null
  serviceError.value = ''
  sharing.value = false
}

function resetForSession() {
  revision++
  stop()
  detail.value = null
  task.value = null
  taskId.value = 0
  loading.value = false
  busy.value = false
  error.value = sessionKey.value ? '' : '请重新登录'
  taskError.value = ''
  storageError.value = ''
  clearShare()
}

watch(sessionKey, resetForSession, { flush: 'sync' })

function current(rev: number, start: string) {
  return visible && rev === revision && !!start && sessionKey.value === start
}

async function loadService(serviceId: number, rev: number, start: string) {
  try {
    const result = await getServiceDetail(serviceId)
    if (current(rev, start))
      service.value = result
  }
  catch (e) {
    if (current(rev, start))
      serviceError.value = outfitError(e, '关联服务暂不可用')
  }
}

async function load() {
  const rev = ++revision
  stop()
  const start = sessionKey.value
  detail.value = null
  task.value = null
  taskId.value = 0
  error.value = ''
  taskError.value = ''
  storageError.value = ''
  clearShare()
  if (!Number.isSafeInteger(id) || id <= 0 || !start) {
    error.value = start ? '方案编号无效' : '请先登录'
    return
  }
  loading.value = true
  try {
    const result = await savedOutfit(id)
    if (!current(rev, start))
      return
    detail.value = result
    const scope = getOutfitSessionSnapshot()
    taskId.value = readTask(scope, id)
    if (result.outfit.service_id)
      void loadService(result.outfit.service_id, rev, start)
    if (taskId.value)
      void checkTask(rev, start)
  }
  catch (e) {
    if (current(rev, start))
      error.value = outfitError(e, '加载方案失败')
  }
  finally {
    if (current(rev, start))
      loading.value = false
  }
}

async function checkTask(rev = revision, start = sessionKey.value) {
  if (!taskId.value || !current(rev, start))
    return
  stop()
  const requested = taskId.value
  const request = ++taskRequest
  try {
    const result = await mannequinRender(requested, id)
    if (!current(rev, start) || taskId.value !== requested || taskRequest !== request)
      return
    task.value = result
    taskError.value = ''
    if (result.status === 'succeeded') {
      const refreshed = await savedOutfit(id)
      if (!current(rev, start) || taskId.value !== requested || taskRequest !== request)
        return
      detail.value = {
        ...refreshed,
        outfit: {
          ...refreshed.outfit,
          mannequin_image_ref: refreshed.outfit.mannequin_image_ref || result.image_ref,
        },
      }
    }
    if (result.status === 'pending' || result.status === 'processing')
      timer = setTimeout(() => { void checkTask(rev, start) }, 3000)
  }
  catch (e) {
    if (current(rev, start) && taskRequest === request)
      taskError.value = outfitError(e, '任务状态获取失败')
  }
}

async function generate() {
  if (busy.value || !detail.value || !sessionKey.value || !requireBusinessAccess())
    return
  const rev = revision
  const start = sessionKey.value
  const scope = getOutfitSessionSnapshot()
  if (!scope)
    return
  busy.value = true
  taskError.value = ''
  storageError.value = ''
  try {
    const created = await createMannequinRender(id)
    try {
      writeMannequinTaskRecovery(scope, id, created)
    }
    catch {
      if (current(rev, start))
        storageError.value = '无法保存任务编号，离开页面后可能无法恢复状态。'
    }
    if (!current(rev, start))
      return
    taskId.value = created
    task.value = null
    void checkTask(rev, start)
  }
  catch (e) {
    if (current(rev, start))
      taskError.value = outfitError(e, '提交失败，请检查任务后重试')
  }
  finally {
    if (current(rev, start))
      busy.value = false
  }
}

async function createShareLink() {
  if (!requireBusinessAccess() || !service.value || sharing.value)
    return
  const start = sessionKey.value
  if (!start || !visible)
    return
  const rev = revision
  const generation = ++shareGeneration
  const serviceId = service.value.service.id
  sharing.value = true
  claimUrl.value = ''
  try {
    const expiresAt = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString()
    const response = await createServiceClaimLink(serviceId, expiresAt)
    if (!current(rev, start) || generation !== shareGeneration)
      return
    if (!response.url || !response.link_id)
      throw new Error('服务端未返回有效领取链接。')
    claimUrl.value = response.url
    copyShareLink()
    try {
      const serviceResponse = await getServiceDetail(serviceId)
      if (!current(rev, start) || generation !== shareGeneration)
        return
      service.value = serviceResponse
    }
    catch (e) {
      if (!current(rev, start) || generation !== shareGeneration)
        return
      serviceError.value = outfitError(e, '领取链接已创建，但服务记录刷新失败')
    }
  }
  catch (e) {
    if (!current(rev, start) || generation !== shareGeneration)
      return
    uni.showToast({ title: outfitError(e, '创建分享链接失败'), icon: 'none' })
  }
  finally {
    sharing.value = false
  }
}

function copyShareLink() {
  if (!claimUrl.value)
    return
  uni.setClipboardData({
    data: claimUrl.value,
    success: () => uni.showToast({ title: '领取链接已复制', icon: 'success' }),
    fail: () => uni.showToast({ title: '链接已创建，请手动复制下方地址', icon: 'none' }),
  })
}

function revokeLink(linkId: number) {
  const start = sessionKey.value
  const rev = revision
  if (!service.value || !start || !visible || !requireBusinessAccess())
    return
  const generation = ++shareGeneration
  const serviceId = service.value.service.id
  uni.showModal({
    title: '撤销领取链接',
    content: '撤销后顾客将无法再使用该链接。',
    success: async (result) => {
      if (!result.confirm || !current(rev, start) || generation !== shareGeneration)
        return
      try {
        await revokeServiceClaimLink(serviceId, linkId)
        if (!current(rev, start) || generation !== shareGeneration)
          return
        if (claimUrl.value)
          claimUrl.value = ''
        const refreshed = await getServiceDetail(serviceId)
        if (current(rev, start) && generation === shareGeneration)
          service.value = refreshed
      }
      catch (e) {
        if (current(rev, start) && generation === shareGeneration)
          uni.showToast({ title: outfitError(e, '撤销失败'), icon: 'none' })
      }
    },
  })
}

onLoad((query) => {
  id = typeof query?.id === 'string' && /^[1-9]\d*$/.test(query.id) ? Number(query.id) : 0
})

onShow(() => {
  visible = true
  if (!requireBusinessAccess()) {
    visible = false
    return
  }
  void load()
})

onHide(() => {
  visible = false
  revision++
  stop()
  busy.value = false
})

onUnmounted(() => {
  visible = false
  revision++
  stop()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <text v-if="loading && !detail" class="block text-[25rpx] text-[#68756a]">加载中…</text>
    <view v-if="error" class="mb-3">
      <text class="block text-[24rpx] text-[#b54747]">{{ error }}</text>
      <wd-button v-if="!detail" size="small" plain @click="load">
        重试
      </wd-button>
    </view>
    <view v-if="detail" class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[36rpx] font-semibold">{{ detail.outfit.summary || detail.outfit.title || '搭配方案' }}</text>
      <text class="mt-2 block text-[25rpx]">{{ detail.outfit.description || '暂无说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="(path, index) in schemeImages" :key="`${detail.outfit.id}-${index}`" class="mr-2 inline-block h-[180rpx] w-[180rpx]">
          <GarmentImage :path="path" :preview-paths="schemeImages" />
        </view>
      </scroll-view>
      <wd-button
        class="mt-4 w-full" type="primary"
        :disabled="busy || (!!taskId && !task && !taskError) || task?.status === 'pending' || task?.status === 'processing'"
        @click="generate"
      >
        {{ mannequinImage ? '重试' : '一键假人试穿' }}
      </wd-button>
      <view v-if="generating || mannequinImage" class="mt-6">
        <text class="block text-[29rpx] font-semibold">假人展示图</text>
        <text class="mt-2 block text-[24rpx] text-[#68756a]">仅为假人搭配视觉预览，并非本人上身效果。</text>
        <view v-if="generating" class="mt-3 h-[600rpx] flex items-center justify-center rounded-[18rpx] bg-[#e9ebe4]" role="status">
          <wd-loading type="wave" size="56" color="#4f6f52" text="正在生成假人展示图…" />
        </view>
        <view v-else class="mt-3 h-[600rpx] w-full">
          <MannequinImage :path="mannequinImage" />
        </view>
      </view>
      <text v-if="task?.status === 'failed'" class="mt-3 block text-[24rpx] text-[#b54747]">
        生成失败：{{ task.error_message || task.error_code || '请重试' }}
      </text>
      <text v-if="taskError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ taskError }}</text>
      <text v-if="storageError" class="mt-3 block text-[24rpx] text-[#b54747]">{{ storageError }}</text>
      <wd-button v-if="taskError && taskId" class="mt-3" size="small" plain @click="checkTask()">
        刷新任务状态
      </wd-button>
    </view>

    <view v-if="detail" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[29rpx] font-semibold">分享给顾客（可选）</text>
      <text class="mt-2 block text-[24rpx] text-[#68756a]">{{ service ? `关联服务 #${service.service.id}。创建的领取链接有效 24 小时；链接创建不代表顾客已领取。` : serviceError || '该方案没有可用于分享的关联服务。' }}</text>
      <text v-if="claimUrl" class="overflow-wrap-anywhere mt-3 block rounded-[12rpx] bg-[#f5f6f2] p-3 text-[22rpx] text-[#48604d]" user-select>
        {{ claimUrl }}
      </text>
      <wd-button v-if="claimUrl" class="mt-3" size="small" variant="plain" @click="copyShareLink">
        复制当前链接
      </wd-button>
      <wd-button v-if="service" class="mt-3" size="small" type="primary" :loading="sharing" :disabled="sharing" @click="createShareLink">
        创建并复制领取链接
      </wd-button>
      <view v-for="link in service?.claim_links || []" :key="link.id" class="mt-3 flex items-center justify-between border-t border-[#f0f1ec] pt-3">
        <view class="min-w-0 flex-1">
          <text class="block text-[25rpx] font-semibold">{{ link.revoked_at ? '已撤销' : new Date(link.expires_at).getTime() <= Date.now() ? '已过期' : '有效' }}</text>
          <text class="mt-1 block text-[22rpx] text-[#818a81]">失效时间：{{ link.expires_at }}</text>
        </view>
        <text v-if="!link.revoked_at && new Date(link.expires_at).getTime() > Date.now()" class="ml-2 text-[23rpx] text-[#9c6257]" @click="revokeLink(link.id)">
          撤销
        </text>
      </view>
    </view>
  </view>
</template>
