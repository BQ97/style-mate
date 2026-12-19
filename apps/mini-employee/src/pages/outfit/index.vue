<script setup lang="ts">
import type { SavedDetail } from '@/api/saved-outfits'
import { mannequinRender, savedOutfit, savedOutfits } from '@/api/saved-outfits'
import { requireBusinessAccess } from '@/router/access'
import GarmentImage from '@/components/GarmentImage.vue'
import { outfitError } from './errors'
import { readTask } from './saved-state'
import { getOutfitSessionSnapshot } from './session'

definePage({ style: { navigationBarTitleText: '搭配方案' } })

const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})
const entries = ref<SavedDetail[]>([])
const renderStates = ref<Record<number, string>>({})
const page = ref(0)
const lastPage = ref(1)
const loading = ref(false)
const error = ref('')
let revision = 0

function reset() {
  revision++
  entries.value = []
  renderStates.value = {}
  page.value = 0
  lastPage.value = 1
  loading.value = false
  error.value = ''
}

watch(sessionKey, reset, { flush: 'sync' })

async function load() {
  if (loading.value || page.value >= lastPage.value || !sessionKey.value)
    return
  if (!requireBusinessAccess())
    return
  const current = revision
  const start = sessionKey.value
  const scope = getOutfitSessionSnapshot()
  loading.value = true
  error.value = ''
  try {
    const result = await savedOutfits(page.value + 1)
    const details = await Promise.all(result.data.map(item => savedOutfit(item.id)))
    const statuses = await Promise.all(details.map(async (detail) => {
      const taskId = readTask(scope, detail.outfit.id)
      if (!taskId)
        return [detail.outfit.id, ''] as const
      try {
        const task = await mannequinRender(taskId, detail.outfit.id)
        return [detail.outfit.id, task.status] as const
      }
      catch {
        return [detail.outfit.id, 'unknown'] as const
      }
    }))
    if (current !== revision || sessionKey.value !== start)
      return
    entries.value.push(...details)
    Object.assign(renderStates.value, Object.fromEntries(statuses))
    page.value++
    lastPage.value = result.lastPage
  }
  catch (e) {
    if (current === revision && sessionKey.value === start)
      error.value = outfitError(e, '加载方案失败')
  }
  finally {
    if (current === revision)
      loading.value = false
  }
}

function refresh() {
  reset()
  void load()
}

function openMannequin(id: number) {
  if (requireBusinessAccess())
    uni.navigateTo({ url: `/pages/outfit/detail?id=${id}` })
}

function openTryOn(id: number) {
  if (requireBusinessAccess())
    uni.navigateTo({ url: `/pages/try-on/index?outfit_id=${id}` })
}

function openGarmentTryOn() {
  if (requireBusinessAccess())
    uni.navigateTo({ url: '/pages/try-on/index' })
}

function openEditor() {
  if (requireBusinessAccess())
    uni.navigateTo({ url: '/pages/outfit/editor' })
}

function outfitImages(entry: SavedDetail) {
  return entry.items.map(item => item.item_snapshot.image_ref).filter((path): path is string => !!path)
}

function imageStatus(entry: SavedDetail) {
  const state = renderStates.value[entry.outfit.id]
  if (state === 'pending' || state === 'processing')
    return '展示图生成中'
  if (state === 'failed')
    return '展示图生成失败'
  if (state === 'unknown')
    return '展示图任务状态暂不可用'
  return entry.outfit.mannequin_image_ref ? '已有展示图' : '未生成展示图'
}

onShow(() => {
  refresh()
})

onReachBottom(load)

onUnmounted(() => {
  revision++
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-24 text-[#252b25]">
    <text class="block text-[40rpx] font-semibold">搭配方案</text>
    <text class="mt-2 block text-[24rpx] text-[#68756a]">查看已保存方案，进入假人穿搭或本人虚拟试穿。</text>
    <view v-for="entry in entries" :key="entry.outfit.id" class="mt-3 rounded-[18rpx] bg-white p-4" @click="openMannequin(entry.outfit.id)">
      <text class="block text-[30rpx] font-semibold">{{ entry.outfit.summary || entry.outfit.title || '搭配方案' }}</text>
      <text class="mt-2 block text-[24rpx] text-[#68756a]">门店衣橱 · {{ entry.items.length }} 件单品</text>
      <text class="mt-2 block text-[25rpx]">{{ entry.outfit.description || '暂无说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="(path, index) in outfitImages(entry)" :key="`${entry.outfit.id}-${index}`" class="mr-2 inline-block h-[150rpx] w-[150rpx]">
          <GarmentImage :path="path" :preview-paths="outfitImages(entry)" />
        </view>
      </scroll-view>
      <text class="mt-2 block text-[24rpx] text-[#68756a]">{{ imageStatus(entry) }}</text>
      <view class="mt-3 flex gap-2">
        <wd-button size="small" plain @click.stop="openMannequin(entry.outfit.id)">
          假人穿搭
        </wd-button>
        <wd-button size="small" plain @click.stop="openTryOn(entry.outfit.id)">
          一键试穿
        </wd-button>
      </view>
    </view>
    <text v-if="!loading && !error && !entries.length" class="mt-4 block text-[25rpx] text-[#68756a]">暂无已保存方案</text>
    <text v-if="error" class="mt-4 block text-[24rpx] text-[#b54747]">{{ error }}</text>
    <wd-button v-if="error || page < lastPage" class="mt-3" size="small" variant="plain" :disabled="loading" @click="error ? refresh() : load()">
      {{ error ? '重试' : '加载更多' }}
    </wd-button>
    <text v-if="loading" class="mt-4 block text-[24rpx] text-[#68756a]">加载中…</text>
    <wd-button class="mt-5 w-full" type="primary" @click="openEditor">
      ＋ 创建新搭配
    </wd-button>
    <wd-button class="mt-3 w-full" variant="plain" @click="openGarmentTryOn">
      按衣物试穿
    </wd-button>
  </view>
</template>
