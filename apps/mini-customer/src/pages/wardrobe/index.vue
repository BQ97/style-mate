<script setup lang="ts">
import type { WardrobeFilters } from '@/api/wardrobe'
import { getWardrobePage } from '@/api/wardrobe'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import GarmentImage from './components/GarmentImage.vue'
import { garmentGenderLabels, topRoleLabels } from './garment-form'
import { createWardrobeState, garmentDetailUrl } from './wardrobe-state'

definePage({ style: { navigationBarTitleText: '我的衣橱', navigationBarBackgroundColor: '#f1f1f1', enablePullDownRefresh: true } })

const tokenStore = useTokenStore()
const session = computed(() => tokenStore.hasLogin ? tokenStore.validToken : '')
const wardrobe = createWardrobeState(() => tokenStore.hasLogin ? tokenStore.validToken : '', getWardrobePage)
const state = wardrobe.state
function imagePaths() {
  return state.items.map(piece => piece.image_ref)
}
const taxonomy = useTaxonomy(() => session.value)
const taxonomyState = taxonomy.state
const draft = reactive<{ category_id: number | null, color_id: number | null, season_id: number | null, occasion_id: number | null }>({ category_id: null, color_id: null, season_id: null, occasion_id: null })
watch(session, () => {
  taxonomy.reset()
}, { flush: 'sync' })

function applyFilters() {
  const filters: WardrobeFilters = {}
  if (draft.category_id !== null)
    filters.category_id = draft.category_id
  if (draft.color_id !== null)
    filters.color_id = draft.color_id
  if (draft.season_id !== null)
    filters.season_id = draft.season_id
  if (draft.occasion_id !== null)
    filters.occasion_id = draft.occasion_id
  void wardrobe.refresh(filters)
}
watch(draft, applyFilters, { flush: 'sync' })
function openDetail(id: number) {
  uni.navigateTo({ url: garmentDetailUrl(id) })
}
function openAddPage() {
  uni.navigateTo({ url: '/pages/wardrobe/add' })
}
onShow(() => {
  void taxonomy.load()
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
      <text class="mt-1 block text-[22rpx] text-[#899189]">按分类和标签精确筛选，留空表示全部</text>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">分类</text>
        <TaxonomySingleSelect v-model="draft.category_id" :options="taxonomyState.data?.categories ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部分类" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">颜色</text>
        <TaxonomySingleSelect v-model="draft.color_id" :options="taxonomyState.data?.colors ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部颜色" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">季节</text>
        <TaxonomySingleSelect v-model="draft.season_id" :options="taxonomyState.data?.seasons ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部季节" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">场合</text>
        <TaxonomySingleSelect v-model="draft.occasion_id" :options="taxonomyState.data?.occasions ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部场合" />
      </view>
      <text v-if="taxonomyState.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
      <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
        <text class="text-[22rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
        <wd-button size="small" plain @click="taxonomy.load(true)">
          重试
        </wd-button>
      </view>
    </view>
    <view class="mb-4 mt-6 flex justify-between text-[23rpx] text-[#899189]">
      <text>个人衣物</text><text v-if="state.page">{{ state.total }} 件</text>
    </view>
    <view v-if="state.items.length" class="grid grid-cols-2 gap-x-2 gap-y-7">
      <view v-for="piece in state.items" :key="piece.id" @click="openDetail(piece.id)">
        <view class="h-[320rpx]">
          <GarmentImage :path="piece.image_ref" :preview-paths="imagePaths()" />
        </view>
        <text class="mt-2 block text-[27rpx]">{{ piece.subcategory_label ? `${piece.category_label} · ${piece.subcategory_label}` : piece.category_label }}</text>
        <text class="mt-1 block text-[23rpx] text-[#8d958d]">{{ piece.color_label || '未填写颜色' }} · {{ piece.season_labels.join(' / ') || '未填写季节' }}</text>
        <text class="mt-1 block text-[22rpx] text-[#8d958d]">{{ piece.gender ? garmentGenderLabels[piece.gender] : '适用性别待确认' }}<template v-if="piece.top_role"> · {{ topRoleLabels[piece.top_role] }}</template></text>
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
