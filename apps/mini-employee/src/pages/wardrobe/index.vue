<script setup lang="ts">
import type { GarmentTaxonomy, TaxonomyOption } from '@/api/taxonomy'
import type { RecognitionSessionScope, WardrobeItem, WardrobeListFilters, WardrobeSource } from '@/api/wardrobe'
import { getGarmentTaxonomy } from '@/api/taxonomy'
import { clearRecognitionImagesExcept, getWardrobeItems, isValidRecognitionScope } from '@/api/wardrobe'
import { fetchPrivateImage } from '@/api/images'
import { requireBusinessAccess } from '@/router/access'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'

definePage({
  style: { navigationBarTitleText: '门店衣橱' },
  onReachBottomDistance: 80,
  enablePullDownRefresh: true,
})

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const isGuest = computed(() => !tokenStore.updateNowTime().hasLogin)
const sourceOptions = [
  { label: '全部来源', value: '' },
  { label: '手动录入', value: 'manual' },
  { label: '识别录入', value: 'recognition' },
  { label: '商品候选', value: 'store_product' },
]
const taxonomy = ref<GarmentTaxonomy | null>(null)
const taxonomyState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const categories = computed(() => [
  { label: '全部', value: '' },
  ...(taxonomy.value?.categories ?? []).map(category => ({ label: category.label, value: String(category.id) })),
])
type FilterKey = 'category_id' | 'color_id' | 'season_id' | 'occasion_id' | 'source'
const filters = reactive({
  category_id: null as number | null,
  color_id: null as number | null,
  season_id: null as number | null,
  occasion_id: null as number | null,
  source: '' as '' | WardrobeSource,
})
function filterOptions(emptyLabel: string, options: TaxonomyOption[] | undefined) {
  return [
    { label: emptyLabel, value: '' },
    ...(options ?? []).map(option => ({ label: option.label, value: String(option.id) })),
  ]
}
const filterRows = computed(() => [
  { key: 'color_id' as const, options: filterOptions('不限颜色', taxonomy.value?.colors) },
  { key: 'season_id' as const, options: filterOptions('不限季节', taxonomy.value?.seasons) },
  { key: 'occasion_id' as const, options: filterOptions('不限场合', taxonomy.value?.occasions) },
  { key: 'source' as const, options: sourceOptions },
])
const activeCategory = computed({
  get: () => filters.category_id === null ? '' : String(filters.category_id),
  set: (value: string) => setFilter('category_id', value),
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
const hasFilters = computed(() => Object.values(filters).some(value => value !== null && value !== ''))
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
    ...(filters.source ? { source: filters.source } : {}),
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

function setFilter(key: FilterKey, value: string) {
  if (key === 'source') {
    if (filters.source === value)
      return
    filters.source = value as typeof filters.source
  }
  else {
    const id = value ? Number(value) : null
    if (filters[key] === id)
      return
    filters[key] = id
  }
  void loadWardrobe()
}

function isSelected(key: FilterKey, value: string) {
  if (key === 'source')
    return filters.source === value
  return filters[key] === (value ? Number(value) : null)
}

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

function openRecognition() {
  if (requireBusinessAccess())
    uni.navigateTo({ url: '/pages/wardrobe/recognize' })
}
</script>

<template>
  <view class="wardrobe-page">
    <view class="page-head">
      <text class="title">精选单品</text>
      <text class="store-name">{{ branchStore.currentBranch?.name || '浏览模式' }}</text>
    </view>
    <view class="search">
      <wd-search v-model="searchQuery" variant="filled" hide-cancel placeholder-left placeholder="搜索已加载衣物" :maxlength="140" />
    </view>
    <view class="category-tabs">
      <wd-tabs v-model="activeCategory" slidable="always" color="#344e39" inactive-color="#5f6c61">
        <wd-tab v-for="category in categories" :key="category.value" :name="category.value" :title="category.label" />
      </wd-tabs>
    </view>
    <view class="filter-groups">
      <view v-for="optionGroup in filterRows" :key="optionGroup.key" class="filter-row">
        <text
          v-for="option in optionGroup.options"
          :key="option.value || 'all'"
          class="filter-chip"
          :class="{ selected: isSelected(optionGroup.key, option.value) }"
          @click="setFilter(optionGroup.key, option.value)"
        >
          {{ option.label }}
        </text>
      </view>
    </view>
    <view v-if="taxonomyState === 'error' && !taxonomy" class="search-hint" @click="loadTaxonomy">
      分类规则加载失败，点击重试；当前仅可按来源筛选。
    </view>
    <view class="count-row">
      <text>{{ activeCategoryLabel }}</text>
      <text>{{ requestState === 'ready' ? `共 ${total} 件` : isGuest ? '登录后查看' : '门店衣橱' }}</text>
    </view>
    <view v-if="searchQuery.trim()" class="search-hint">
      关键词仅匹配已加载记录；服务端当前未提供关键词筛选。
    </view>
    <view v-if="requestState === 'loading' && !items.length" class="wardrobe-empty">
      <text class="wardrobe-empty-title">正在加载门店衣物</text>
    </view>
    <view v-else-if="requestState === 'forbidden'" class="wardrobe-empty">
      <text class="wardrobe-empty-title">{{ isGuest ? '登录后查看门店衣物' : '当前账号无权查看此门店' }}</text>
      <text class="wardrobe-empty-note">{{ isGuest ? '浏览模式不会展示门店私有衣物' : '请确认当前有效门店成员身份' }}</text>
    </view>
    <view v-else-if="requestState === 'error' && !items.length" class="wardrobe-empty">
      <text class="wardrobe-empty-title">衣物列表加载失败</text>
      <text class="wardrobe-empty-note">网络或服务暂时不可用，请重试。</text>
      <wd-button class="retry-button" size="small" @click="loadWardrobe()">
        重试
      </wd-button>
    </view>
    <view v-else-if="requestState === 'ready' && !visibleItems.length" class="wardrobe-empty">
      <text class="wardrobe-empty-title">{{ searchQuery.trim() || hasFilters ? '没有符合条件的衣物' : '本店衣橱还是空的' }}</text>
      <text class="wardrobe-empty-note">{{ searchQuery.trim() || hasFilters ? '调整筛选条件后再试试' : '添加第一件门店衣物，开始建立共享衣橱' }}</text>
    </view>
    <view v-else-if="visibleItems.length" class="grid">
      <view v-for="item in visibleItems" :key="item.id" class="piece" @click="openDetail(item.id)">
        <view class="visual">
          <image v-if="imageSources[item.id]" :src="imageSources[item.id]" mode="aspectFill" class="piece-image" />
          <text v-else class="no-image">暂无图片</text>
          <text class="source-badge">{{ getDisplaySource(item.source) }}</text>
        </view>
        <text class="piece-name">{{ item.subcategory_label || item.category_label || item.subcategory || item.category || '未分类' }}</text>
        <text class="piece-info">{{ [item.color_label || item.color, (item.season_labels.length ? item.season_labels : item.seasons).join('、')].filter(Boolean).join(' · ') || '未填写颜色与季节' }}</text>
        <template v-if="item.source === 'store_product'">
          <text class="price">{{ item.price == null ? '未设价格' : `¥${item.price}` }} · {{ getSaleStatus(item.sale_status) }}</text>
        </template>
      </view>
    </view>
    <view v-if="loadingMore" class="loading-more">
      正在加载更多…
    </view>
    <view v-else-if="requestState === 'error' && items.length" class="load-more" @click="loadWardrobe(false)">
      加载失败，点击重试
    </view>
    <view v-else-if="requestState === 'ready' && page < lastPage" class="load-more" @click="loadNextPage">
      加载更多
    </view>
    <view class="secondary-action" @click="openRecognition">
      拍照识别单件衣物 ↗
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
  --wot-tabs-nav-bg: transparent;
  --wot-tabs-nav-line-bg: #435b49;
  --wot-tabs-nav-item-padding: 20rpx 18rpx;
  --wot-tabs-nav-item-font-size: 28rpx;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  padding: 34rpx 32rpx 230rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
  /* #ifdef MP-WEIXIN */
  padding-bottom: calc(88rpx + 32px);
  /* #endif */
}
.page-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 12rpx;
}
.title {
  font-size: 40rpx;
  font-weight: 650;
}
.store-name {
  max-width: 50%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 24rpx;
  color: #68756a;
}
.search {
  margin-top: 24rpx;
}
.category-tabs {
  margin-top: 20rpx;
}
.count-row {
  display: flex;
  justify-content: space-between;
  margin: 28rpx 2rpx 18rpx;
  font-size: 23rpx;
  color: #899189;
}
.grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 28rpx 18rpx;
}
.piece {
  min-width: 0;
}
.visual {
  height: 290rpx;
  border-radius: 15rpx;
  display: grid;
  place-items: center;
  position: relative;
  overflow: hidden;
}
.linen {
  background: #e8e5dc;
}
.slate {
  background: #e1e4df;
}
.olive {
  background: #e0e6df;
}
.brown {
  background: #ebe4dc;
}
.shape {
  width: 136rpx;
  height: 188rpx;
  background: linear-gradient(110deg, #faf8f0, #cfcbbf);
  clip-path: polygon(30% 0, 70% 0, 100% 20%, 84% 39%, 75% 31%, 78% 100%, 22% 100%, 25% 31%, 16% 39%, 0 20%);
}
.slate .shape {
  background: linear-gradient(90deg, #626b65, #929a92);
  clip-path: polygon(17% 0, 83% 0, 78% 42%, 68% 100%, 51% 100%, 49% 47%, 32% 100%, 13% 100%, 22% 42%);
}
.olive .shape {
  background: linear-gradient(100deg, #788775, #a6b09f);
}
.brown .shape {
  background: linear-gradient(100deg, #665a50, #978678);
  clip-path: polygon(18% 0, 82% 0, 78% 100%, 54% 100%, 50% 42%, 46% 100%, 22% 100%);
}
.placeholder {
  position: absolute;
  right: 12rpx;
  bottom: 10rpx;
  color: #858c84;
  font-size: 21rpx;
}
.piece-name,
.piece-info,
.price {
  display: block;
}
.piece-name {
  margin-top: 13rpx;
  font-size: 27rpx;
}
.piece-info {
  margin-top: 7rpx;
  color: #8d958d;
  font-size: 23rpx;
}
.price {
  margin-top: 8rpx;
  color: #536751;
  font-size: 25rpx;
  font-weight: 600;
}
.empty-state {
  --wot-empty-icon-color: #9aa098;
  --wot-empty-text-color: #5f6c61;
  --wot-empty-text-font-size: 28rpx;
  padding: 90rpx 20rpx 20rpx;
}
.empty-desc {
  display: block;
  margin-top: 14rpx;
  font-size: 24rpx;
  color: #9aa098;
}
.add-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  /* #ifdef MP-WEIXIN */
  bottom: 16px;
  /* #endif */
  /* #ifdef H5 */
  bottom: calc(16px + var(--window-bottom, 50px));
  /* #endif */
  /* #ifndef H5 || MP-WEIXIN */
  bottom: calc(66px + env(safe-area-inset-bottom));
  /* #endif */
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
.wardrobe-empty {
  min-height: 440rpx;
  border-radius: 16rpx;
  background: #fff;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.wardrobe-empty-title {
  font-size: 29rpx;
  color: #536751;
}
.wardrobe-empty-note {
  margin-top: 14rpx;
  font-size: 23rpx;
  color: #9aa098;
}
.secondary-action {
  margin: 28rpx 0;
  text-align: center;
  color: #536d59;
  font-size: 25rpx;
}
.piece-image {
  width: 100%;
  height: 100%;
}
.no-image {
  color: #858c84;
  font-size: 23rpx;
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
.filter-groups {
  margin-top: 16rpx;
}
.filter-row {
  display: flex;
  gap: 12rpx;
  overflow: auto;
  padding: 8rpx 0;
  white-space: nowrap;
}
.filter-chip {
  flex: none;
  padding: 10rpx 16rpx;
  border-radius: 24rpx;
  background: #fff;
  color: #68756a;
  font-size: 21rpx;
}
.filter-chip.selected {
  color: #46624d;
  background: #e2ebe1;
}
.search-hint,
.loading-more,
.load-more {
  padding: 14rpx 0;
  color: #899189;
  font-size: 21rpx;
  text-align: center;
}
.retry-button {
  margin-top: 24rpx;
}
</style>
