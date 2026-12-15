<script setup lang="ts">
import type { OutfitRecord } from '@/api/outfit'
import { listOutfits } from '@/api/outfit'
import { requireBusinessAccess } from '@/router/access'
import { clearLegacyOutfitStorage, getOutfitIdentityKey, getOutfitSessionSnapshot, isSameOutfitSession } from './session'

definePage({ style: { navigationBarTitleText: '搭配方案' } })

const activeStatus = ref<'saved' | 'draft'>('saved')
const statuses = [
  { label: '已保存', value: 'saved' as const },
  { label: '草稿', value: 'draft' as const },
]
const outfits = ref<OutfitRecord[]>([])
const currentPage = ref(1)
const lastPage = ref(1)
const loading = ref(false)
const loadError = ref('')
const visibleOutfits = computed(() => outfits.value.filter(outfit => outfit.status === activeStatus.value))
let requestGeneration = 0
let observedIdentity = getOutfitIdentityKey()

async function loadOutfits(page = 1) {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return

  const generation = ++requestGeneration
  loading.value = true
  loadError.value = ''
  try {
    const response = await listOutfits({ current_page: page, per_page: 20 })
    if (generation !== requestGeneration || !isSameOutfitSession(session))
      return
    outfits.value = response.data
    currentPage.value = response.current_page
    lastPage.value = response.last_page
  }
  catch (error) {
    if (generation !== requestGeneration || !isSameOutfitSession(session))
      return
    loadError.value = error instanceof Error ? error.message : '方案列表加载失败'
  }
  finally {
    if (generation === requestGeneration)
      loading.value = false
  }
}

watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  clearLegacyOutfitStorage()
  requestGeneration += 1
  outfits.value = []
  currentPage.value = 1
  lastPage.value = 1
  loading.value = false
  loadError.value = '员工或门店已切换，请重新加载方案列表。'
}, { flush: 'sync' })

onShow(() => {
  void loadOutfits(currentPage.value)
})
onHide(() => {
  requestGeneration += 1
  outfits.value = []
  loading.value = false
})

function openEditor() {
  uni.navigateTo({ url: '/pages/outfit/editor' })
}

function openDetail(outfit: OutfitRecord) {
  uni.navigateTo({ url: `/pages/outfit/detail?id=${outfit.id}` })
}

function changeStatus(status: 'saved' | 'draft') {
  activeStatus.value = status
  if (outfits.value.length === 0)
    void loadOutfits(1)
}

function previousPage() {
  if (currentPage.value > 1)
    void loadOutfits(currentPage.value - 1)
}

function nextPage() {
  if (currentPage.value < lastPage.value)
    void loadOutfits(currentPage.value + 1)
}
</script>

<template>
  <view class="list-page">
    <text class="eyebrow">OUTFIT PLANS</text>
    <text class="title">搭配方案</text>
    <text class="description">查看当前门店有权方案及保存时的衣物快照。</text>
    <view class="status-row">
      <text v-for="status in statuses" :key="status.value" :class="{ active: activeStatus === status.value }" @click="changeStatus(status.value)">{{ status.label }}</text>
    </view>
    <view v-if="loadError" class="empty-card">
      <text class="empty-title">方案列表加载失败</text>
      <text class="empty-note">{{ loadError }}</text>
      <wd-button size="small" variant="plain" @click="loadOutfits(currentPage)">
        重新加载
      </wd-button>
    </view>
    <view v-else-if="loading && outfits.length === 0" class="empty-card">
      <text class="empty-title">正在加载方案…</text>
    </view>
    <view v-else-if="visibleOutfits.length === 0" class="empty-card">
      <text class="empty-title">暂无{{ activeStatus === 'saved' ? '已保存' : '草稿' }}方案</text>
      <text class="empty-note">这里只展示服务端返回的当前门店方案。</text>
    </view>
    <view v-else class="outfit-list">
      <view v-for="outfit in visibleOutfits" :key="outfit.id" class="outfit-card" @click="openDetail(outfit)">
        <view class="outfit-copy">
          <text class="outfit-title">{{ outfit.title || `搭配方案 #${outfit.id}` }}</text>
          <text v-if="outfit.plan_gender" class="outfit-note">方案类型：{{ outfit.plan_gender === 'male' ? '男装' : '女装' }}</text>
          <text class="outfit-note">{{ outfit.description || '文字说明暂无' }}</text>
          <text class="outfit-meta">#{{ outfit.id }} · {{ outfit.status === 'saved' ? '已保存' : '草稿' }} · {{ outfit.created_at }}</text>
        </view>
        <text class="outfit-arrow">›</text>
      </view>
    </view>
    <view v-if="lastPage > 1" class="pagination">
      <text @click="previousPage">上一页</text>
      <text>{{ currentPage }} / {{ lastPage }}</text>
      <text @click="nextPage">下一页</text>
    </view>
    <wd-button class="create-button" type="primary" size="large" round @click="openEditor">
      开始新搭配 ↗
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.list-page {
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
.status-row {
  display: flex;
  gap: 20rpx;
  margin-top: 30rpx;
}
.status-row text {
  padding: 16rpx 28rpx;
  border-radius: 32rpx;
  color: #7e887e;
  background: #fff;
  font-size: 25rpx;
}
.status-row .active {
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
.outfit-list {
  margin-top: 28rpx;
}
.outfit-card {
  display: flex;
  align-items: center;
  margin-bottom: 18rpx;
  padding: 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.outfit-copy {
  display: flex;
  flex: 1;
  flex-direction: column;
}
.outfit-title {
  font-size: 28rpx;
  font-weight: 650;
}
.outfit-note {
  margin-top: 10rpx;
  color: #68756a;
  font-size: 24rpx;
  line-height: 1.5;
}
.outfit-meta {
  margin-top: 12rpx;
  color: #929b92;
  font-size: 21rpx;
}
.outfit-arrow {
  margin-left: 18rpx;
  color: #8a938a;
  font-size: 40rpx;
}
.pagination {
  display: flex;
  justify-content: space-between;
  margin: 20rpx 8rpx 120rpx;
  color: #647064;
  font-size: 24rpx;
}
.create-button {
  position: fixed;
  right: 32rpx;
  bottom: calc(24px + env(safe-area-inset-bottom));
  left: 32rpx;
  width: auto;
  margin: 0;
  --wot-button-primary-bg: #435b49;
}
</style>
