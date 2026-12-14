<script setup lang="ts">
import type { WardrobeFilters } from '@/api/wardrobe'
import { getWardrobePage } from '@/api/wardrobe'
import { useTokenStore } from '@/store/token'
import GarmentImage from './components/GarmentImage.vue'
import { createWardrobeState, garmentDetailUrl } from './wardrobe-state'

definePage({ style: { navigationBarTitleText: '我的衣橱', navigationBarBackgroundColor: '#f1f1f1', enablePullDownRefresh: true } })

const tokenStore = useTokenStore()
const wardrobe = createWardrobeState(() => tokenStore.hasLogin ? tokenStore.validToken : '', getWardrobePage)
const state = wardrobe.state
const draft = reactive({ category: '', color: '', season: '', occasion: '', source: '' })
const sources = [{ value: '', label: '全部来源' }, { value: 'manual', label: '手动录入' }, { value: 'recognition', label: '识别录入' }]

function applyFilters() {
  const filters: WardrobeFilters = {}
  for (const key of ['category', 'color', 'season', 'occasion'] as const) {
    const value = draft[key].trim()
    if (value)
      filters[key] = value
  }
  if (draft.source === 'manual' || draft.source === 'recognition')
    filters.source = draft.source
  void wardrobe.refresh(filters)
}
function resetFilters() {
  Object.assign(draft, { category: '', color: '', season: '', occasion: '', source: '' })
  applyFilters()
}
function openDetail(id: number) {
  uni.navigateTo({ url: garmentDetailUrl(id) })
}
function openAddPage() {
  uni.navigateTo({ url: '/pages/wardrobe/add' })
}
onShow(() => {
  void wardrobe.refresh()
})
onReachBottom(() => {
  void wardrobe.loadMore()
})
onPullDownRefresh(async () => {
  try {
    await wardrobe.refresh()
  }
  finally {
    uni.stopPullDownRefresh()
  }
})
onUnmounted(wardrobe.dispose)
</script>

<template>
  <view class="wardrobe-page min-h-screen px-4 pb-32 pt-5">
    <view class="flex items-end justify-between">
      <text class="text-[40rpx] font-semibold">我的衣橱</text><text class="text-[24rpx] text-[#68756a]">把喜欢的单品收进来</text>
    </view>
    <view class="mt-5 rounded-[18rpx] bg-white p-4">
      <text class="block text-[26rpx] font-semibold">筛选衣物</text>
      <text class="mt-1 block text-[22rpx] text-[#899189]">按分类和标签编码精确筛选，留空表示全部</text>
      <view class="grid grid-cols-2 mt-3 gap-3">
        <input v-model="draft.category" class="filter-input" placeholder="分类编码，如 tops" :maxlength="50">
        <input v-model="draft.color" class="filter-input" placeholder="颜色编码，如 black" :maxlength="50">
        <input v-model="draft.season" class="filter-input" placeholder="季节编码，如 spring" :maxlength="50">
        <input v-model="draft.occasion" class="filter-input" placeholder="场合编码，如 daily" :maxlength="100">
      </view>
      <view class="mt-3 flex flex-wrap gap-2">
        <text v-for="source in sources" :key="source.label" class="source-chip" :class="{ active: draft.source === source.value }" @click="draft.source = source.value">{{ source.label }}</text>
      </view>
      <view class="mt-4 flex gap-3">
        <wd-button size="small" type="primary" @click="applyFilters">
          应用筛选
        </wd-button>
        <wd-button size="small" plain @click="resetFilters">
          清除筛选
        </wd-button>
      </view>
    </view>
    <view class="mb-4 mt-6 flex justify-between text-[23rpx] text-[#899189]">
      <text>个人衣物</text><text v-if="state.page">{{ state.total }} 件</text>
    </view>
    <view v-if="state.items.length" class="grid grid-cols-2 gap-x-2 gap-y-7">
      <view v-for="piece in state.items" :key="piece.id" @click="openDetail(piece.id)">
        <view class="h-[320rpx]">
          <GarmentImage :path="piece.image_ref" />
        </view>
        <text class="mt-2 block text-[27rpx]">{{ piece.subcategory ? `${piece.category} · ${piece.subcategory}` : piece.category }}</text>
        <text class="mt-1 block text-[23rpx] text-[#8d958d]">{{ piece.color || '未填写颜色' }} · {{ piece.seasons.join(' / ') || '未填写季节' }}</text>
      </view>
    </view>
    <view v-if="state.loading" class="py-5 text-center text-[24rpx] text-[#899189]">
      加载中…
    </view>
    <view v-else-if="state.error" class="py-5 text-center">
      <text class="mb-3 block text-[24rpx] text-[#899189]">{{ state.error }}</text>
      <wd-button size="small" plain @click="wardrobe.loadMore">
        重试
      </wd-button>
    </view>
    <wd-empty v-else-if="state.page && !state.items.length" tip="暂无匹配衣物" />
    <view v-else-if="state.page && state.page >= state.lastPage" class="py-5 text-center text-[24rpx] text-[#899189]">
      没有更多了
    </view>
    <wd-button class="add-button" type="primary" size="large" round @click="openAddPage">
      ＋ 添加衣物
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.wardrobe-page {
  background: var(--style-mate-page-background, #f1f1f1);
  color: var(--style-mate-text-primary, #252b25);
}
.filter-input {
  padding: 14rpx;
  border-radius: 12rpx;
  background: #f2f3ee;
  font-size: 23rpx;
}
.source-chip {
  padding: 12rpx 20rpx;
  border-radius: 28rpx;
  background: #f2f3ee;
  color: #69766b;
  font-size: 23rpx;
}
.source-chip.active {
  background: #e2ebe1;
  color: #46624d;
}
.add-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  bottom: 16px;
  width: auto;
  margin: 0;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
</style>
