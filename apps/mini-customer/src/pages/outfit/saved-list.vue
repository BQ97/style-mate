<script setup lang="ts">
import type { SavedDetail } from '@/api/saved-outfits'
import { mannequinRender, savedOutfit, savedOutfits } from '@/api/saved-outfits'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { outfitError } from './errors'
import { outfitSource, readTask } from './saved-state'

definePage({ style: { navigationBarTitleText: '已保存方案' } })
const token = useTokenStore()
const user = useUserStore()
const session = () => token.hasLogin ? token.validToken : ''
const favorites = ref(false)
const entries = ref<SavedDetail[]>([])
const renderStates = ref<Record<number, string>>({})
const page = ref(0)
const lastPage = ref(1)
const loading = ref(false)
const error = ref('')
let revision = 0
watch(session, () => {
  revision++
  entries.value = []
  renderStates.value = {}
  page.value = 0
  lastPage.value = 1
  loading.value = false
  error.value = ''
}, { flush: 'sync' })
async function load() {
  if (loading.value || page.value >= lastPage.value || !token.ensureValidSession())
    return
  const current = revision
  const start = session()
  loading.value = true
  error.value = ''
  try {
    if (!user.userInfo)
      await user.fetchUserInfo()
    if (revision !== current || session() !== start)
      return
    const owner = user.userInfo?.id
    if (!owner)
      throw new Error('无法确认当前账号')
    const result = await savedOutfits(page.value + 1, favorites.value)
    const details = await Promise.all(result.data.map(item => savedOutfit(item.id)))
    const statuses = await Promise.all(details.map(async (detail) => {
      const taskId = readTask(owner, detail.outfit.id)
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
    if (revision !== current || session() !== start)
      return
    entries.value.push(...details)
    Object.assign(renderStates.value, Object.fromEntries(statuses))
    page.value++
    lastPage.value = result.lastPage
  }
  catch (e) {
    if (revision === current && session() === start)
      error.value = outfitError(e, '加载方案失败')
  }
  finally {
    if (revision === current)
      loading.value = false
  }
}
function refresh(value = favorites.value) {
  revision++
  favorites.value = value
  entries.value = []
  renderStates.value = {}
  page.value = 0
  lastPage.value = 1
  loading.value = false
  error.value = ''
  void load()
}
function openMannequin(id: number) {
  uni.navigateTo({ url: `/pages/outfit/saved-detail?id=${id}` })
}
function openTryOn(id: number) {
  uni.navigateTo({ url: `/pages/try-on/index?outfit_id=${id}` })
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
onShow(() => refresh())
onReachBottom(load)
onUnmounted(() => {
  revision++
})
</script>

<template>
  <view class="min-h-screen p-4 pb-20">
    <view class="flex gap-2">
      <wd-button size="small" :variant="favorites ? 'plain' : 'base'" @click="refresh(false)">
        全部方案
      </wd-button>
      <wd-button size="small" :variant="favorites ? 'base' : 'plain'" @click="refresh(true)">
        我的收藏
      </wd-button>
    </view>
    <view v-for="entry in entries" :key="entry.outfit.id" class="mt-3 rounded-[18rpx] bg-white p-4" @click="openMannequin(entry.outfit.id)">
      <text class="block font-semibold">{{ entry.outfit.title || '搭配方案' }} {{ entry.outfit.favorited ? '★' : '' }}</text>
      <text class="mt-2 block text-[24rpx]">{{ outfitSource(entry) }} · {{ entry.items.length }} 件单品</text>
      <text class="mt-2 block">{{ entry.outfit.description || '暂无说明' }}</text>
      <scroll-view scroll-x class="mt-3 whitespace-nowrap">
        <view v-for="(path, index) in outfitImages(entry)" :key="`${entry.outfit.id}-${index}`" class="mr-2 inline-block h-[150rpx] w-[150rpx]">
          <GarmentImage :path="path" :preview-paths="outfitImages(entry)" />
        </view>
      </scroll-view>
      <text class="mt-2 block text-[24rpx]">{{ imageStatus(entry) }}</text>
      <view class="mt-3 flex gap-2">
        <wd-button size="small" plain @click.stop="openMannequin(entry.outfit.id)">
          假人穿搭
        </wd-button>
        <wd-button size="small" plain @click.stop="openTryOn(entry.outfit.id)">
          一键试穿
        </wd-button>
      </view>
    </view>
    <text v-if="!loading && !error && !entries.length" class="mt-4 block">暂无{{ favorites ? '收藏方案' : '已保存方案' }}</text>
    <text v-if="error" class="mt-4 block">{{ error }}</text>
    <wd-button v-if="error || page < lastPage" class="mt-3" size="small" :disabled="loading" @click="load">
      {{ error ? '重试' : '加载更多' }}
    </wd-button>
    <text v-if="loading" class="mt-4 block">加载中…</text>
  </view>
</template>
