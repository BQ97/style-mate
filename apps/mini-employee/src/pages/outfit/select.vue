<script setup lang="ts">
import type { Garment } from '@/api/outfit'
import { getStoreGarment, listStoreGarments } from '@/api/outfit'
import { requireBusinessAccess } from '@/router/access'
import {
  clearLegacyOutfitStorage,
  getOutfitIdentityKey,
  getOutfitSessionSnapshot,
  getOutfitStorageKey,
  isSameOutfitSession,
} from './session'

definePage({ style: { navigationBarTitleText: '挑选门店衣物' } })

const keyword = ref('')
const activeSource = ref<'store_wardrobe' | 'store_product'>('store_wardrobe')
const sources = [
  { label: '门店衣橱', value: 'store_wardrobe' as const },
  { label: '门店商品', value: 'store_product' as const },
]
const garments = ref<Garment[]>([])
const pendingIds = ref<number[]>([])
const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(false)
const loadError = ref('')
const requestedGarmentId = ref<number | null>(null)
let requestedIdentityKey = ''
let requestGeneration = 0
let observedIdentity = getOutfitIdentityKey()

function selectionStorageKey() {
  const session = getOutfitSessionSnapshot()
  return session ? getOutfitStorageKey('selected-garments', session) : ''
}

function loadSavedSelection() {
  pendingIds.value = []
  clearLegacyOutfitStorage()
  const key = selectionStorageKey()
  const value: unknown = key ? uni.getStorageSync(key) : undefined
  pendingIds.value = Array.isArray(value)
    ? [...new Set(value.filter((id): id is number => Number.isSafeInteger(id) && id > 0))]
    : []
}

function normalizeGarmentId(value: unknown): number | null {
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
}

async function loadPage(page = 1, append = false) {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return

  const generation = ++requestGeneration
  loading.value = true
  loadError.value = ''
  try {
    const response = await listStoreGarments({
      current_page: page,
      per_page: 20,
      ...(activeSource.value === 'store_product' ? { source: 'store_product' } : {}),
    })
    if (generation !== requestGeneration || !isSameOutfitSession(session))
      return
    const candidates = response.data.filter(item => activeSource.value === 'store_product'
      ? item.source === 'store_product' && item.sale_status === 'available'
      : item.source !== 'store_product')
    garments.value = append ? [...garments.value, ...candidates] : candidates
    currentPage.value = response.current_page
    lastPage.value = response.last_page
    total.value = response.total
  }
  catch (error) {
    if (generation !== requestGeneration || !isSameOutfitSession(session))
      return
    loadError.value = error instanceof Error ? error.message : '门店衣物加载失败'
  }
  finally {
    if (generation === requestGeneration)
      loading.value = false
  }
}

async function includeRequestedGarment() {
  const session = getOutfitSessionSnapshot()
  const generation = requestGeneration
  const initialSource = activeSource.value
  if (requestedGarmentId.value === null
    || !session
    || requestedIdentityKey !== getOutfitIdentityKey()) {
    return
  }

  try {
    const response = await getStoreGarment(requestedGarmentId.value)
    if (generation !== requestGeneration
      || !isSameOutfitSession(session)
      || requestedIdentityKey !== getOutfitIdentityKey()) {
      return
    }
    const garment = response.garment
    if (garment.store_id !== session.storeId) {
      uni.showToast({ title: '该衣物不属于当前门店', icon: 'none' })
      return
    }
    if (garment.source === 'store_product' && garment.sale_status !== 'available') {
      uni.showToast({ title: '该门店商品当前不可选', icon: 'none' })
      return
    }
    if (garment.source === 'store_product' && activeSource.value !== 'store_product') {
      if (activeSource.value !== initialSource)
        return
      activeSource.value = 'store_product'
      garments.value = []
      await loadPage()
      if (activeSource.value !== 'store_product'
        || !isSameOutfitSession(session)
        || requestedIdentityKey !== getOutfitIdentityKey()) {
        return
      }
    }
    if (!pendingIds.value.includes(garment.id) && pendingIds.value.length >= 20) {
      uni.showToast({ title: '已达最多 20 件的选择上限', icon: 'none' })
      return
    }
    if (!pendingIds.value.includes(garment.id))
      pendingIds.value = [...pendingIds.value, garment.id]
    if (!garments.value.some(item => item.id === garment.id))
      garments.value = [garment, ...garments.value]
  }
  catch {
    if (!isSameOutfitSession(session) || requestedIdentityKey !== getOutfitIdentityKey())
      return
    uni.showToast({ title: '该衣物已删除或当前账号无权使用', icon: 'none' })
  }
}

watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  clearLegacyOutfitStorage()
  requestGeneration += 1
  requestedIdentityKey = ''
  requestedGarmentId.value = null
  garments.value = []
  pendingIds.value = []
  currentPage.value = 1
  lastPage.value = 1
  total.value = 0
  loading.value = false
  loadError.value = '员工或门店已切换，请重新打开选品页。'
}, { flush: 'sync' })

onLoad((query) => {
  if (!requireBusinessAccess())
    return

  loadSavedSelection()
  requestedGarmentId.value = normalizeGarmentId(query?.garmentId)
  requestedIdentityKey = getOutfitIdentityKey()
  void loadPage().then(includeRequestedGarment)
})

const visibleGarments = computed(() => {
  const search = keyword.value.trim().toLocaleLowerCase()
  if (!search)
    return garments.value

  return garments.value.filter(garment =>
    [garment.id, garment.category, garment.category_label, garment.subcategory, garment.subcategory_label, garment.color, garment.color_label, garment.source]
      .some(value => String(value ?? '').toLocaleLowerCase().includes(search)),
  )
})

function toggleGarment(garment: Garment) {
  if (pendingIds.value.includes(garment.id)) {
    pendingIds.value = pendingIds.value.filter(id => id !== garment.id)
    return
  }
  if (pendingIds.value.length >= 20) {
    uni.showToast({ title: '一次最多选择 20 件衣物', icon: 'none' })
    return
  }
  pendingIds.value = [...pendingIds.value, garment.id]
}

function changeSource(source: 'store_wardrobe' | 'store_product') {
  activeSource.value = source
  currentPage.value = 1
  garments.value = []
  void loadPage()
}

function loadMore() {
  if (!loading.value && currentPage.value < lastPage.value)
    void loadPage(currentPage.value + 1, true)
}

function confirmSelection() {
  if (!requireBusinessAccess())
    return
  const key = selectionStorageKey()
  if (key) {
    uni.setStorageSync(key, [...new Set(pendingIds.value)])
  }
  uni.navigateBack()
}

function cancelSelection() {
  uni.navigateBack()
}
</script>

<template>
  <view class="select-page">
    <text class="eyebrow">SELECT PIECES</text>
    <text class="title">挑选门店衣物</text>
    <text class="description">这一步可跳过。只能选择当前门店有权且仍可选的衣物。</text>
    <wd-search v-model="keyword" class="search" placeholder="搜索已加载的衣物" hide-cancel />
    <view class="source-row">
      <text v-for="source in sources" :key="source.value" :class="{ active: activeSource === source.value }" @click="changeSource(source.value)">{{ source.label }}</text>
    </view>
    <view v-if="loadError" class="empty-card">
      <text class="empty-title">门店衣物加载失败</text>
      <text class="empty-note">{{ loadError }}</text>
      <wd-button size="small" variant="plain" @click="loadPage()">
        重新加载
      </wd-button>
    </view>
    <view v-else-if="loading && garments.length === 0" class="empty-card">
      <text class="empty-title">正在加载门店衣物…</text>
    </view>
    <view v-else-if="visibleGarments.length === 0" class="empty-card">
      <text class="empty-title">{{ total === 0 ? '当前来源暂无可选衣物' : '当前页没有匹配衣物' }}</text>
      <text class="empty-note">{{ total === 0 ? '门店衣橱为空或当前筛选下没有可选衣物；可以返回后不选品直接生成。' : '试试其他关键词或加载下一页。' }}</text>
    </view>
    <view v-else class="garment-list">
      <view v-for="garment in visibleGarments" :key="garment.id" class="garment-row" @click="toggleGarment(garment)">
        <view class="garment-copy">
          <text class="garment-name">{{ garment.subcategory_label || garment.subcategory || garment.category_label || garment.category || '门店衣物' }} · #{{ garment.id }}</text>
          <text class="garment-note">{{ [garment.color_label || garment.color, garment.source === 'store_product' ? '门店商品' : '门店衣橱'].filter(Boolean).join(' · ') }}</text>
        </view>
        <text class="garment-select" :class="{ selected: pendingIds.includes(garment.id) }">{{ pendingIds.includes(garment.id) ? '已选' : '选择' }}</text>
      </view>
    </view>
    <view v-if="currentPage < lastPage" class="load-more" @click="loadMore">
      {{ loading ? '正在加载…' : `加载更多（${total} 件）` }}
    </view>
    <text class="selection-count">已选 {{ pendingIds.length }} / 20 件</text>
    <view class="actions">
      <wd-button class="back-button" variant="plain" @click="cancelSelection">
        取消
      </wd-button>
      <wd-button class="confirm-button" type="primary" size="large" round @click="confirmSelection">
        确认选择 ↗
      </wd-button>
    </view>
  </view>
</template>

<style scoped lang="scss">
.select-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 170rpx;
  box-sizing: border-box;
  color: #252b25;
  background: #f1f1f1;
}
.eyebrow {
  display: block;
  color: #8a938a;
  font-size: 23rpx;
  letter-spacing: 2rpx;
}
.title {
  display: block;
  margin-top: 14rpx;
  font-size: 40rpx;
  font-weight: 650;
}
.description {
  display: block;
  margin-top: 12rpx;
  color: #818a81;
  font-size: 26rpx;
  line-height: 1.5;
}
.search {
  margin-top: 28rpx;
}
.source-row {
  display: flex;
  gap: 14rpx;
  margin-top: 26rpx;
}
.source-row text {
  padding: 14rpx 20rpx;
  border-radius: 30rpx;
  color: #7e887e;
  background: #fff;
  font-size: 23rpx;
}
.source-row .active {
  color: #46624d;
  background: #e2ebe1;
  font-weight: 600;
}
.empty-card {
  display: flex;
  min-height: 360rpx;
  margin-top: 28rpx;
  padding: 28rpx;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  border-radius: 18rpx;
  background: #fff;
}
.empty-title {
  font-size: 28rpx;
}
.empty-note {
  margin-top: 14rpx;
  color: #818a81;
  font-size: 24rpx;
  line-height: 1.6;
  text-align: center;
}
.garment-list {
  margin-top: 24rpx;
  padding: 0 24rpx;
  border-radius: 18rpx;
  background: #fff;
}
.garment-row {
  display: flex;
  min-height: 100rpx;
  align-items: center;
  border-bottom: 1rpx solid #f0f1ec;
}
.garment-copy {
  display: flex;
  flex: 1;
  flex-direction: column;
}
.garment-name {
  font-size: 26rpx;
  font-weight: 600;
}
.garment-note {
  margin-top: 8rpx;
  color: #818a81;
  font-size: 22rpx;
}
.garment-select {
  padding: 10rpx 20rpx;
  border-radius: 24rpx;
  color: #667366;
  background: #f2f3ee;
  font-size: 22rpx;
}
.garment-select.selected {
  color: #46624d;
  background: #e2ebe1;
}
.load-more,
.selection-count {
  display: block;
  margin-top: 20rpx;
  color: #818a81;
  font-size: 23rpx;
  text-align: center;
}
.actions {
  position: fixed;
  right: 32rpx;
  bottom: calc(24px + env(safe-area-inset-bottom));
  left: 32rpx;
  display: flex;
  gap: 18rpx;
}
.back-button {
  flex: 1;
  margin: 0;
}
.confirm-button {
  flex: 2;
  margin: 0;
  --wot-button-primary-bg: #435b49;
}
</style>
