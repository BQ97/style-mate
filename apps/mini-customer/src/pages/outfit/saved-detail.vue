<script setup lang="ts">
import type { RenderTask, SavedDetail } from '@/api/saved-outfits'
import { createMannequinRender, deleteSavedOutfit, mannequinRender, savedOutfit, setSavedFavorite } from '@/api/saved-outfits'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import MannequinImage from './components/MannequinImage.vue'
import { outfitError } from './errors'
import { outfitSource, readTask, snapshotReason, taskKey } from './saved-state'
import { planGenderLabels } from './draft'
import { garmentGenderLabels, topRoleLabels } from '@/pages/wardrobe/garment-form'

definePage({ style: { navigationBarTitleText: '方案详情' } })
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
      // Only the current outfit reference is authoritative, never the task result image.
      const refreshed = await savedOutfit(id)
      if (!current(rev, start) || taskId.value !== requested || taskRequest !== request)
        return
      detail.value = refreshed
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
async function favorite() {
  if (busy.value || !detail.value)
    return
  const rev = revision
  const start = session()
  const next = !detail.value.outfit.favorited
  busy.value = true
  try {
    await setSavedFavorite(id, next)
    if (current(rev, start) && detail.value)
      detail.value.outfit.favorited = next
  }
  catch (e) {
    if (current(rev, start))
      error.value = outfitError(e, '收藏操作失败')
  }
  finally {
    if (current(rev, start))
      busy.value = false
  }
}
function tryOn() {
  if (detail.value && !busy.value)
    uni.navigateTo({ url: `/pages/try-on/index?outfit_id=${detail.value.outfit.id}` })
}
function rebuild() {
  uni.navigateTo({ url: '/pages/outfit/editor' })
}
function remove() {
  if (busy.value || !detail.value)
    return
  const rev = revision
  const start = session()
  const owner = user.userInfo?.id
  busy.value = true
  uni.showModal({
    title: '删除方案',
    content: '确定删除此方案吗？删除后无法恢复。',
    success: async (result) => {
      if (!result.confirm || !current(rev, start)) {
        if (current(rev, start))
          busy.value = false
        return
      }
      try {
        await deleteSavedOutfit(id)
        if (current(rev, start)) {
          if (owner)
            uni.removeStorageSync(taskKey(owner, id))
          detail.value = null
          uni.navigateBack()
        }
      }
      catch (e) {
        if (current(rev, start))
          error.value = outfitError(e, '删除失败')
      }
      finally {
        if (current(rev, start))
          busy.value = false
      }
    },
    fail: () => {
      if (current(rev, start))
        busy.value = false
    },
  })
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
  <view class="min-h-screen p-4 pb-20">
    <text v-if="loading" class="block">加载中…</text>
    <view v-if="error" class="mb-3">
      <text class="block">{{ error }}</text>
      <wd-button v-if="!detail" size="small" @click="load">
        重试
      </wd-button>
    </view>
    <view v-if="detail" class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[36rpx] font-semibold">{{ detail.outfit.title || '搭配方案' }}</text>
      <text v-if="detail.outfit.plan_gender" class="mt-2 block text-[24rpx] text-[#68756a]">方案类型：{{ planGenderLabels[detail.outfit.plan_gender] }}</text>
      <text class="mt-2 block">{{ outfitSource(detail) }} · {{ detail.items.length }} 件单品</text>
      <text class="mt-2 block">{{ detail.outfit.description || '暂无说明' }}</text>
      <view v-for="item in detail.items" :key="item.position" class="flex gap-3 border-b py-3">
        <view class="h-[100rpx] w-[100rpx] shrink-0">
          <GarmentImage :path="item.item_snapshot.image_ref" />
        </view>
        <view>
          <text class="block">{{ item.position }} · {{ item.item_snapshot.category_label }} · {{ item.item_snapshot.color_label || '未填写颜色' }}</text>
          <text v-if="item.item_snapshot.gender || item.item_snapshot.top_role" class="block text-[23rpx]">{{ item.item_snapshot.gender ? `适用性别：${garmentGenderLabels[item.item_snapshot.gender]}` : '' }} {{ item.item_snapshot.top_role ? `角色：${topRoleLabels[item.item_snapshot.top_role]}` : '' }}</text>
          <text class="block">{{ snapshotReason(detail, item.item_snapshot.id) }}</text>
        </view>
      </view>
      <text class="mt-3 block text-[24rpx]">展示保存时的衣物快照，原衣物删除后仍可查看。</text>
      <view class="mt-4 flex gap-2">
        <wd-button size="small" :disabled="busy" @click="favorite">
          {{ detail.outfit.favorited ? '取消收藏' : '收藏' }}
        </wd-button>
        <wd-button size="small" plain :disabled="busy" @click="tryOn">
          本人试穿
        </wd-button>
        <wd-button size="small" plain :disabled="busy" @click="remove">
          删除
        </wd-button>
      </view>
      <text class="mt-6 block font-semibold">假人展示图</text>
      <text class="mt-2 block text-[24rpx]">仅为假人搭配视觉预览，并非本人上身效果。</text>
      <view v-if="detail.items.some(item => !item.item_snapshot.image_ref)" class="mt-3">
        <text class="block">方案快照中有衣物缺图，衣橱补图不会更新此方案快照。</text>
        <text class="mt-2 block">请先在“我的衣橱”编辑个人衣物并补图；已删除衣物或门店商品请改选其他有图衣物。然后重新选衣物、发起新的搭配生成并保存新方案，再到新方案详情生成假人图。原文字方案会保留；新生成可能消耗每日额度，组合也可能不同。</text>
        <wd-button class="mt-2" size="small" plain @click="rebuild">
          去创建新方案
        </wd-button>
      </view>
      <view v-if="detail.outfit.mannequin_image_ref" class="mt-3 h-[600rpx]">
        <MannequinImage :path="detail.outfit.mannequin_image_ref" />
      </view>
      <text v-if="task?.status === 'pending' || task?.status === 'processing'" class="mt-3 block">展示图生成中…</text>
      <text v-else-if="task?.status === 'failed'" class="mt-3 block">生成失败：{{ task.error_message || task.error_code || '请重试' }}</text>
      <text v-else-if="task?.status === 'succeeded' && !detail.outfit.mannequin_image_ref" class="mt-3 block">当前方案没有有效展示图，请重新生成。</text>
      <text v-else-if="!detail.outfit.mannequin_image_ref" class="mt-3 block">尚未生成展示图</text>
      <text v-if="taskError" class="mt-3 block">{{ taskError }}</text>
      <text v-if="storageError" class="mt-3 block">{{ storageError }}</text>
      <wd-button v-if="taskError && taskId" class="mt-3" size="small" plain @click="checkTask()">
        刷新任务状态
      </wd-button>
      <wd-button class="mt-3" size="small" :disabled="busy || (!!taskId && !task && !taskError) || task?.status === 'pending' || task?.status === 'processing'" @click="generate">
        {{ task?.status === 'failed' ? '重试生成' : detail.outfit.mannequin_image_ref ? '重新生成' : '生成展示图' }}
      </wd-button>
    </view>
  </view>
</template>
