<script setup lang="ts">
import type { RenderTask, SavedDetail } from '@/api/saved-outfits'
import { createMannequinRender, mannequinRender, savedOutfit } from '@/api/saved-outfits'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import MannequinImage from './components/MannequinImage.vue'
import { outfitError } from './errors'
import { readTask, taskKey } from './saved-state'

definePage({ style: { navigationBarTitleText: '假人穿搭' } })
const token = useTokenStore()
const user = useUserStore()
const session = () => token.hasLogin ? token.validToken : ''
const detail = ref<SavedDetail | null>(null)
const task = ref<RenderTask | null>(null)
const taskId = ref(0)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const taskError = ref('')
const storageError = ref('')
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
let timer: ReturnType<typeof setTimeout> | undefined
let visible = false
function stop() {
  if (timer)
    clearTimeout(timer)
  timer = undefined
}
watch(session, () => {
  revision++
  stop()
  detail.value = null
  task.value = null
  taskId.value = 0
  loading.value = false
  busy.value = false
  error.value = '请重新登录'
}, { flush: 'sync' })
function current(rev: number, start: string) {
  return visible && rev === revision && !!start && session() === start
}
async function load() {
  const rev = ++revision
  stop()
  const start = session()
  detail.value = null
  task.value = null
  taskId.value = 0
  error.value = ''
  taskError.value = ''
  storageError.value = ''
  if (!Number.isSafeInteger(id) || id <= 0 || !start) {
    error.value = start ? '方案编号无效' : '请先登录'
    return
  }
  loading.value = true
  try {
    if (!user.userInfo)
      await user.fetchUserInfo()
    if (!current(rev, start))
      return
    if (!user.userInfo?.id)
      throw new Error('无法确认当前账号')
    const result = await savedOutfit(id)
    if (!current(rev, start))
      return
    detail.value = result
    taskId.value = readTask(user.userInfo.id, id)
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
async function checkTask(rev = revision, start = session()) {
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
  if (busy.value || !detail.value || !user.userInfo?.id || !session())
    return
  const rev = revision
  const start = session()
  const owner = user.userInfo.id
  busy.value = true
  taskError.value = ''
  try {
    const created = await createMannequinRender(id)
    try {
      uni.setStorageSync(taskKey(owner, id), created)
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
onLoad((query) => {
  id = typeof query?.id === 'string' && /^[1-9]\d*$/.test(query.id) ? Number(query.id) : 0
})
onShow(() => {
  visible = true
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
  <view class="p-4 pb-20">
    <text v-if="loading" class="block">加载中…</text>
    <view v-if="error" class="mb-3">
      <text class="block">{{ error }}</text>
      <wd-button v-if="!detail" size="small" @click="load">
        重试
      </wd-button>
    </view>
    <view v-if="detail" class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[36rpx] font-semibold">{{ detail.outfit.title || '搭配方案' }}</text>
      <text class="mt-2 block">{{ detail.outfit.description || '暂无说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view
          v-for="(path, index) in schemeImages" :key="`${detail.outfit.id}-${index}`"
          class="mr-2 inline-block h-[180rpx] w-[180rpx]"
        >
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
        <text class="block font-semibold">假人展示图</text>
        <text class="mt-2 block text-[24rpx]">仅为假人搭配视觉预览，并非本人上身效果。</text>
        <view
          v-if="generating" class="mt-3 h-[600rpx] flex items-center justify-center rounded-[18rpx] bg-[#e9ebe4]"
          role="status"
        >
          <wd-loading type="wave" size="56" color="#4f6f52" text="正在生成假人展示图…" />
        </view>
        <view v-else class="mt-3 h-[600rpx] w-full">
          <MannequinImage :path="mannequinImage" />
        </view>
      </view>
      <text v-if="task?.status === 'failed'" class="mt-3 block">
        生成失败：{{ task.error_message || task.error_code || '请重试'
        }}
      </text>
      <text v-if="taskError" class="mt-3 block">{{ taskError }}</text>
      <text v-if="storageError" class="mt-3 block">{{ storageError }}</text>
      <wd-button v-if="taskError && taskId" class="mt-3" size="small" plain @click="checkTask()">
        刷新任务状态
      </wd-button>
    </view>
  </view>
</template>
