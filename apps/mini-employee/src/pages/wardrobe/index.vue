<script setup lang="ts">
import type { GarmentTaxonomy } from '@/api/taxonomy'
import type { RecognitionSessionScope, WardrobeItem, WardrobeListFilters } from '@/api/wardrobe'
import { getGarmentTaxonomy } from '@/api/taxonomy'
import { clearRecognitionImagesExcept, getWardrobeItems, isValidRecognitionScope } from '@/api/wardrobe'
import { fetchPrivateImage } from '@/api/images'
import { requireBusinessAccess } from '@/router/access'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { garmentGenderLabels, topRoleLabels } from './garment-labels'

definePage({
  style: { navigationBarTitleText: '门店衣橱', navigationBarBackgroundColor: '#f1f1f1' },
  onReachBottomDistance: 80,
  enablePullDownRefresh: true,
})

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const isGuest = computed(() => !tokenStore.updateNowTime().hasLogin)
const taxonomy = ref<GarmentTaxonomy | null>(null)
const taxonomyState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const filters = reactive({
  category_id: null as number | null,
  color_id: null as number | null,
  season_id: null as number | null,
  occasion_id: null as number | null,
})
const searchQuery = ref('')
const items = ref<WardrobeItem[]>([])
const imageSources = reactive<Record<number, string>>({})
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const requestState = ref<'idle' | 'loading' | 'ready' | 'error' | 'forbidden'>('idle')
const loadingMore = ref(false)
const requestSequence = ref(0)
const perPage = 20
const hasFilters = computed(() => Object.values(filters).some(value => value !== null))
const activeCategoryLabel = computed(() => {
  if (filters.category_id === null)
    return '全部单品'
  return taxonomy.value?.categories.find(category => category.id === filters.category_id)?.label ?? '已选分类'
})
const visibleItems = computed(() => {
  const keyword = searchQuery.value.trim().toLocaleLowerCase()
  if (!keyword)
    return items.value
  return items.value.filter((item) => {
    const text = [
      item.category,
      item.category_label,
      item.subcategory,
      item.subcategory_label,
      item.color,
      item.color_label,
      item.secondary_color,
      item.secondary_color_label,
      item.pattern,
      item.pattern_label,
      item.brand,
      item.notes,
    ]
      .filter(Boolean)
      .join(' ')
      .toLocaleLowerCase()
    return text.includes(keyword)
  })
})

function errorCode(error: unknown) {
  if (typeof error !== 'object' || error === null)
    return 0
  if ('statusCode' in error && typeof error.statusCode === 'number' && error.statusCode !== 200)
    return error.statusCode
  if ('code' in error && typeof error.code === 'number')
    return error.code
  return 0
}

async function loadTaxonomy() {
  if (isGuest.value) {
    taxonomy.value = null
    taxonomyState.value = 'idle'
    return
  }
  if (taxonomyState.value === 'loading')
    return
  taxonomyState.value = 'loading'
  try {
    taxonomy.value = await getGarmentTaxonomy()
    taxonomyState.value = 'ready'
  }
  catch {
    taxonomyState.value = 'error'
  }
}

function getDisplaySource(value: WardrobeItem['source']) {
  return value === 'store_product' ? '门店商品候选' : value === 'recognition' ? '识别录入' : '手动录入'
}

function getSaleStatus(value: WardrobeItem['sale_status']) {
  return value === 'available' ? '可售' : value === 'unavailable' ? '不可售' : '未知'
}

async function loadItemImages(rows: WardrobeItem[], sequence: number) {
  await Promise.all(rows.map(async (item) => {
    if (!item.image_ref)
      return
    try {
      const source = await fetchPrivateImage(item.image_ref)
      if (sequence === requestSequence.value)
        imageSources[item.id] = source
    }
    catch {
      if (sequence === requestSequence.value)
        delete imageSources[item.id]
    }
  }))
}

async function loadWardrobe(reset = true) {
  const sequence = ++requestSequence.value
  const sessionScope: RecognitionSessionScope | null = isGuest.value
    ? null
    : {
        employeeId: userStore.userInfo.userId,
        branchId: branchStore.currentBranch?.id || '',
      }
  const activeScope = isValidRecognitionScope(sessionScope) ? sessionScope : null
  clearRecognitionImagesExcept(activeScope)
  if (!activeScope) {
    items.value = []
    total.value = 0
    page.value = 1
    lastPage.value = 1
    Object.keys(imageSources).forEach(key => delete imageSources[Number(key)])
    requestState.value = 'forbidden'
    return
  }
  if (reset) {
    page.value = 1
    items.value = []
    total.value = 0
    lastPage.value = 1
    Object.keys(imageSources).forEach(key => delete imageSources[Number(key)])
  }
  requestState.value = 'loading'
  loadingMore.value = !reset
  const query: WardrobeListFilters = {
    current_page: page.value,
    per_page: perPage,
    ...(filters.category_id ? { category_id: filters.category_id } : {}),
    ...(filters.color_id ? { color_id: filters.color_id } : {}),
    ...(filters.season_id ? { season_id: filters.season_id } : {}),
    ...(filters.occasion_id ? { occasion_id: filters.occasion_id } : {}),
  }

  try {
    const response = await getWardrobeItems(query)
    if (sequence !== requestSequence.value)
      return
    items.value = reset ? response.data : [...items.value, ...response.data]
    total.value = response.total
    page.value = response.current_page
    lastPage.value = response.last_page
    requestState.value = 'ready'
    void loadItemImages(response.data, sequence)
  }
  catch (error) {
    if (sequence !== requestSequence.value)
      return
    requestState.value = errorCode(error) === 403 ? 'forbidden' : 'error'
  }
  finally {
    if (sequence === requestSequence.value)
      loadingMore.value = false
    uni.stopPullDownRefresh()
  }
}

watch(filters, () => {
  void loadWardrobe()
}, { flush: 'sync' })

function loadNextPage() {
  if (requestState.value !== 'ready' || loadingMore.value || page.value >= lastPage.value)
    return
  page.value += 1
  void loadWardrobe(false)
}

onShow(() => {
  void loadTaxonomy()
  void loadWardrobe()
})

onReachBottom(loadNextPage)

onPullDownRefresh(() => {
  void loadTaxonomy()
  void loadWardrobe()
})

function openDetail(id: number) {
  if (requireBusinessAccess())
    uni.navigateTo({ url: `/pages/wardrobe/detail?id=${id}` })
}

function openAddPage() {
  if (requireBusinessAccess())
    uni.navigateTo({ url: '/pages/wardrobe/add' })
}
</script>

<template>
  <view class="wardrobe-page min-h-screen px-4 pb-32 pt-5">
    <view class="flex items-end justify-between">
      <text class="text-[40rpx] font-semibold">门店衣橱</text>
      <text class="text-[24rpx] text-[#68756a]">{{ branchStore.currentBranch?.name || '浏览模式' }}</text>
    </view>
    <view v-if="!isGuest" class="search">
      <wd-search v-model="searchQuery" variant="filled" hide-cancel placeholder-left placeholder="搜索已加载衣物" :maxlength="140" />
    </view>
    <view v-if="!isGuest" class="mt-5 rounded-[18rpx] bg-white p-4">
      <text class="block text-[26rpx] font-semibold">筛选衣物</text>
      <text class="mt-1 block text-[22rpx] text-[#899189]">按分类和标签精确筛选，留空表示全部</text>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">分类</text>
        <TaxonomySingleSelect v-model="filters.category_id" :options="taxonomy?.categories ?? []" :disabled="taxonomyState === 'loading'" show-empty empty-label="全部分类" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">颜色</text>
        <TaxonomySingleSelect v-model="filters.color_id" :options="taxonomy?.colors ?? []" :disabled="taxonomyState === 'loading'" show-empty empty-label="全部颜色" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">季节</text>
        <TaxonomySingleSelect v-model="filters.season_id" :options="taxonomy?.seasons ?? []" :disabled="taxonomyState === 'loading'" show-empty empty-label="全部季节" />
      </view>
      <view class="mt-3">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">场合</text>
        <TaxonomySingleSelect v-model="filters.occasion_id" :options="taxonomy?.occasions ?? []" :disabled="taxonomyState === 'loading'" show-empty empty-label="全部场合" />
      </view>
      <text v-if="taxonomyState === 'loading'" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
      <view v-else-if="taxonomyState === 'error' && !taxonomy" class="mt-2 flex items-center gap-2">
        <text class="text-[22rpx] text-[#b54747]">分类规则加载失败，请重试。</text>
        <wd-button size="small" plain @click="loadTaxonomy()">
          重试
        </wd-button>
      </view>
    </view>
    <view class="mb-4 mt-6 flex justify-between text-[23rpx] text-[#899189]">
      <text>{{ activeCategoryLabel }}</text>
      <text>{{ requestState === 'ready' ? `共 ${total} 件` : isGuest ? '登录后查看' : '门店衣橱' }}</text>
    </view>
    <view v-if="searchQuery.trim()" class="search-hint">
      关键词仅匹配已加载记录；服务端当前未提供关键词筛选。
    </view>
    <view v-if="requestState === 'loading' && !items.length" class="py-5 text-center text-[24rpx] text-[#899189]">
      加载中…
    </view>
    <view v-else-if="requestState === 'forbidden'" class="rounded-[18rpx] bg-white p-4 text-center">
      <text class="block text-[28rpx] text-[#536751]">{{ isGuest ? '登录后查看门店衣物' : '当前账号无权查看此门店' }}</text>
      <text class="mt-2 block text-[23rpx] text-[#9aa098]">{{ isGuest ? '浏览模式不会展示门店私有衣物' : '请确认当前有效门店成员身份' }}</text>
    </view>
    <view v-else-if="requestState === 'error' && !items.length" class="py-5 text-center">
      <text class="mb-3 block text-[24rpx] text-[#899189]">衣物列表加载失败</text>
      <text class="mb-3 block text-[22rpx] text-[#9aa098]">网络或服务暂时不可用，请重试。</text>
      <wd-button size="small" plain @click="loadWardrobe()">
        重试
      </wd-button>
    </view>
    <wd-empty v-else-if="requestState === 'ready' && !visibleItems.length" :tip="searchQuery.trim() || hasFilters ? '没有符合条件的衣物' : '本店衣橱还是空的'" />
    <view v-else-if="visibleItems.length" class="grid grid-cols-2 gap-x-2 gap-y-7">
      <view v-for="item in visibleItems" :key="item.id" class="piece" @click="openDetail(item.id)">
        <view class="relative h-[320rpx]">
          <view class="h-full w-full center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]">
            <image v-if="imageSources[item.id]" :src="imageSources[item.id]" mode="aspectFit" class="h-full w-full" />
            <text v-else class="px-2 text-center text-[24rpx] text-[#899189] leading-normal">暂无图片</text>
          </view>
          <text class="source-badge">{{ getDisplaySource(item.source) }}</text>
        </view>
        <text class="mt-2 block text-[27rpx]">{{ item.subcategory_label ? `${item.category_label} · ${item.subcategory_label}` : item.category_label || item.subcategory || item.category || '未分类' }}</text>
        <text class="mt-1 block text-[23rpx] text-[#8d958d]">{{ item.color_label || item.color || '未填写颜色' }} · {{ (item.season_labels.length ? item.season_labels : item.seasons).join(' / ') || '未填写季节' }}</text>
        <text class="mt-1 block text-[22rpx] text-[#8d958d]">{{ item.gender ? garmentGenderLabels[item.gender] : '适用性别待确认' }}<template v-if="item.top_role"> · {{ topRoleLabels[item.top_role] }}</template></text>
        <text v-if="item.source === 'store_product'" class="price mt-1 block text-[25rpx] text-[#536751] font-semibold">{{ item.price == null ? '未设价格' : `¥${item.price}` }} · {{ getSaleStatus(item.sale_status) }}</text>
      </view>
    </view>
    <view v-if="loadingMore" class="py-5 text-center text-[24rpx] text-[#899189]">
      正在加载更多…
    </view>
    <view v-else-if="requestState === 'error' && items.length" class="py-5 text-center">
      <text class="mb-3 block text-[24rpx] text-[#899189]">加载失败，点击重试</text>
      <wd-button size="small" plain @click="loadWardrobe(false)">
        重试
      </wd-button>
    </view>
    <view v-else-if="requestState === 'ready' && items.length && page >= lastPage" class="py-5 text-center text-[24rpx] text-[#899189]">
      没有更多了
    </view>
    <view v-else-if="requestState === 'ready' && page < lastPage" class="py-5 text-center text-[24rpx] text-[#899189]" @click="loadNextPage">
      加载更多
    </view>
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
  --wot-search-input-color: #252b25;
  --wot-search-icon-color: #718071;
  --wot-search-placeholder-color: #899189;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  background: #f1f1f1;
  color: #252b25;
}
.search {
  margin-top: 24rpx;
}
.source-badge {
  position: absolute;
  top: 12rpx;
  left: 12rpx;
  padding: 6rpx 12rpx;
  border-radius: 20rpx;
  background: #ffffffd9;
  color: #536751;
  font-size: 19rpx;
}
.search-hint {
  padding: 14rpx 0;
  color: #899189;
  font-size: 21rpx;
  text-align: center;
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
