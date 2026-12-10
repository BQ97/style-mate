<script setup lang="ts">
import { sampleGarments } from '@/mock/customer'

definePage({ style: { navigationBarTitleText: '我的衣橱', navigationBarBackgroundColor: '#f1f1f1' } })

const categories = ['全部', '上装', '下装', '外套', '半身裙']
const selectedCategory = ref('全部')
const keyword = ref('')
const filteredGarments = computed(() => sampleGarments.filter(piece =>
  (selectedCategory.value === '全部' || piece.category === selectedCategory.value)
  && `${piece.name}${piece.color}${piece.category}`.includes(keyword.value.trim()),
))

function openAddPage() {
  uni.navigateTo({ url: '/pages/wardrobe/add' })
}
</script>

<template>
  <view class="wardrobe-page min-h-screen bg-[#f1f1f1] px-4 pb-32 pt-5 text-[#252b25]">
    <view class="flex items-end justify-between">
      <text class="text-[40rpx] font-semibold">我的衣橱</text><text class="text-[24rpx] text-[#68756a]">把喜欢的单品收进来</text>
    </view>
    <view class="mt-5">
      <wd-search v-model="keyword" variant="filled" hide-cancel placeholder-left placeholder="搜索衣物、颜色或类别" />
    </view>
    <scroll-view class="mt-5 whitespace-nowrap" scroll-x>
      <text v-for="category in categories" :key="category" class="category-chip" :class="{ active: selectedCategory === category }" @click="selectedCategory = category">{{ category }}</text>
    </scroll-view>
    <view class="mb-4 mt-6 flex justify-between text-[23rpx] text-[#899189]">
      <text>{{ selectedCategory === '全部' ? '全部单品' : selectedCategory }}</text><text>{{ filteredGarments.length }} 件 · 示例数据</text>
    </view>
    <view v-if="filteredGarments.length" class="grid grid-cols-2 gap-x-2 gap-y-7">
      <view v-for="piece in filteredGarments" :key="piece.id">
        <fg-garment-visual :tone="piece.tone" :shape="piece.shape" />
        <text class="mt-2 block text-[27rpx]">{{ piece.name }}</text>
        <text class="mt-1 block text-[23rpx] text-[#8d958d]">{{ piece.color }} · {{ piece.season }}</text>
      </view>
    </view>
    <wd-empty v-else icon="search-line" tip="没有找到匹配衣物" />
    <wd-button class="add-button" type="primary" size="large" round @click="openAddPage">
      ＋ 添加衣物
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.wardrobe-page {
  --wot-search-padding: 0;
  --wot-search-bg: transparent;
  --wot-search-input-bg: #fff;
  --wot-search-input-radius: 16rpx;
  --wot-search-input-height: 86rpx;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
}
.category-chip {
  display: inline-block;
  margin-right: 16rpx;
  padding: 15rpx 24rpx;
  border-radius: 30rpx;
  background: #fff;
  color: #69766b;
  font-size: 25rpx;
}
.category-chip.active {
  background: #e2ebe1;
  color: #46624d;
  font-weight: 600;
}
.add-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
/* #ifdef MP-WEIXIN */
.add-button {
  bottom: 16px;
}
/* #endif */
/* #ifdef H5 */
.add-button {
  bottom: calc(16px + var(--window-bottom, 50px));
}
/* #endif */
/* #ifndef H5 || MP-WEIXIN */
.add-button {
  bottom: calc(66px + env(safe-area-inset-bottom));
}
/* #endif */
</style>
