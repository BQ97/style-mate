<script setup lang="ts">
import type { OutfitDetail } from '@/api/outfit'
import { getOutfit, listOutfits, saveOutfit } from '@/api/outfit'
import { useTokenStore } from '@/store/token'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { outfitError } from './errors'
import { planGenderLabels } from './draft'

definePage({ style: { navigationBarTitleText: '我的搭配', navigationBarBackgroundColor: '#f1f1f1' } })
const token = useTokenStore()
const session = () => token.hasLogin ? token.validToken : ''
const filter = ref<'saved' | 'draft'>('saved')
const outfits = ref<OutfitDetail['outfit'][]>([])
const detail = ref<OutfitDetail | null>(null)
function detailImages() {
  return detail.value?.items.map(item => item.item_snapshot.image_ref) ?? []
}
const page = ref(0)
const lastPage = ref(1)
const loading = ref(false)
const error = ref('')
let revision = 0
watch(session, () => {
  revision++
  outfits.value = []
  detail.value = null
  page.value = 0
  lastPage.value = 1
  error.value = ''
  loading.value = false
}, { flush: 'sync' })
async function load() {
  if (loading.value || page.value >= lastPage.value || !token.ensureValidSession())
    return
  const start = session()
  const current = revision
  loading.value = true
  error.value = ''
  try {
    const result = await listOutfits(page.value + 1, filter.value)
    if (current !== revision || session() !== start)
      return
    outfits.value.push(...result.data)
    page.value++
    lastPage.value = result.lastPage
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = outfitError(e, '加载失败')
  }
  finally {
    if (current === revision)
      loading.value = false
  }
}
function refresh(value = filter.value) {
  revision++
  filter.value = value
  outfits.value = []
  detail.value = null
  page.value = 0
  lastPage.value = 1
  loading.value = false
  error.value = ''
  void load()
}
async function open(id: number) {
  if (loading.value)
    return
  const start = session()
  const current = revision
  loading.value = true
  error.value = ''
  try {
    const result = await getOutfit(id)
    if (current === revision && session() === start)
      detail.value = result
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = outfitError(e, '加载详情失败')
  }
  finally {
    if (current === revision)
      loading.value = false
  }
}
async function saveDraft() {
  if (loading.value || !detail.value)
    return
  const start = session()
  const current = revision
  loading.value = true
  try {
    await saveOutfit(detail.value.outfit.id)
    if (current === revision && session() === start)
      refresh('saved')
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = outfitError(e, '保存失败')
  }
  finally {
    if (current === revision)
      loading.value = false
  }
}
function reason(id: number | null) {
  const reasons = detail.value?.outfit.conditions?.generated_reasons
  if (!Array.isArray(reasons))
    return ''
  const item = reasons.find(value => value && typeof value === 'object' && value.garment_id === id && typeof value.reason === 'string')
  return item?.reason || ''
}
function openEditor() {
  uni.navigateTo({ url: '/pages/outfit/editor' })
}
function openTryOn(outfitId?: number) {
  uni.navigateTo({ url: outfitId ? `/pages/try-on/index?outfit_id=${outfitId}` : '/pages/try-on/index' })
}
function openSavedDetail(outfitId: number) {
  uni.navigateTo({ url: `/pages/outfit/saved-detail?id=${outfitId}` })
}
onShow(() => refresh())
onReachBottom(load)
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-24 text-[#252b25]">
    <text class="block text-[40rpx] font-semibold">我的搭配</text>
    <view class="mt-4 flex gap-2">
      <wd-button size="small" :variant="filter === 'saved' ? 'base' : 'plain'" @click="refresh('saved')">
        已保存
      </wd-button>
      <wd-button size="small" :variant="filter === 'draft' ? 'base' : 'plain'" @click="refresh('draft')">
        草稿
      </wd-button>
    </view>
    <view v-if="detail" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">{{ detail.outfit.title || '搭配方案' }}</text>
      <text v-if="detail.outfit.plan_gender" class="mt-2 block text-[23rpx] text-[#68756a]">方案类型：{{ planGenderLabels[detail.outfit.plan_gender] }}</text>
      <text class="mt-2 block">{{ detail.outfit.description || '暂无说明' }}</text>
      <view v-for="item in detail.items" :key="item.position" class="flex gap-3 border-b border-[#f0f1ec] py-3">
        <view class="h-[80rpx] w-[80rpx]">
          <GarmentImage :path="item.item_snapshot.image_ref" :preview-paths="detailImages()" />
        </view>
        <view><text class="block">{{ item.position }} · {{ item.item_snapshot.category_label }} · {{ item.item_snapshot.color_label || '未填写颜色' }}</text><text class="block text-[23rpx]">{{ reason(item.item_snapshot.id) }}</text></view>
      </view>
      <text class="mt-2 block text-[23rpx] text-[#68756a]">展示保存时的衣物快照，文字方案不依赖假人图。</text>
      <wd-button v-if="detail.outfit.status === 'draft'" class="mt-3" :disabled="loading" @click="saveDraft">
        保存草稿
      </wd-button>
      <wd-button v-if="detail.outfit.status === 'saved'" class="mt-3" variant="plain" @click="openTryOn(detail.outfit.id)">
        试穿此方案
      </wd-button>
      <wd-button v-if="detail.outfit.status === 'saved'" class="mt-3" variant="plain" @click="openSavedDetail(detail.outfit.id)">
        假人图与方案详情
      </wd-button>
      <wd-button class="mt-3" variant="plain" @click="detail = null">
        返回列表
      </wd-button>
    </view>
    <template v-else>
      <view v-for="outfit in outfits" :key="outfit.id" class="mt-3 rounded-[18rpx] bg-white p-4" @click="open(outfit.id)">
        <text class="block font-semibold">{{ outfit.title || '搭配方案' }}</text><text v-if="outfit.plan_gender" class="mt-2 block text-[23rpx] text-[#68756a]">方案类型：{{ planGenderLabels[outfit.plan_gender] }}</text><text class="mt-2 block text-[23rpx]">{{ outfit.description || '暂无说明' }}</text>
      </view>
      <text v-if="!loading && !error && !outfits.length" class="mt-4 block">暂无{{ filter === 'saved' ? '已保存方案' : '草稿' }}</text>
      <wd-button v-if="page < lastPage" class="mt-3" size="small" :disabled="loading" @click="load">
        加载更多
      </wd-button>
    </template>
    <text v-if="error" class="mt-3 block text-[#b54747]">{{ error }}</text>
    <wd-button v-if="error" class="mt-3" size="small" @click="refresh()">
      重试
    </wd-button>
    <wd-button class="mt-7 w-full" type="primary" @click="openEditor">
      ＋ 创建新搭配
    </wd-button>
    <wd-button class="mt-3 w-full" variant="plain" @click="openTryOn()">
      虚拟试穿
    </wd-button>
  </view>
</template>
