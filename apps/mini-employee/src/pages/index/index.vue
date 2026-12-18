<script setup lang="ts">
import type { WardrobeItem } from '@/api/wardrobe'
import { fetchPrivateImage } from '@/api/images'
import { getWardrobeItems } from '@/api/wardrobe'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'

definePage({
  type: 'home',
  style: { navigationBarTitleText: '穿搭伴侣', enablePullDownRefresh: true },
})

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const isGuest = computed(() => !tokenStore.updateNowTime().hasLogin)
const displayName = computed(() => isGuest.value ? '访客' : userStore.userInfo.nickname || '员工')
const avatarInitial = computed(() => displayName.value.slice(0, 1))
const recentItems = ref<WardrobeItem[]>([])
const recentImages = ref<Record<number, string>>({})
const recentState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
let visible = false
let requestId = 0

const quickActions = [
  { icon: '✦', title: 'AI 搭配', note: '从门店衣物开始', tone: 'sage', path: '/pages/outfit/editor' },
  { icon: '◉', title: '虚拟试穿', note: '本人照片的独立预览', tone: 'rose', path: '/pages/try-on/index' },
  { icon: '＋', title: '添加衣物', note: '拍照或手动录入', tone: 'sand', path: '/pages/wardrobe/add' },
  { icon: '▤', title: '已保存方案', note: '查看搭配和假人预览', tone: 'sage', path: '/pages/outfit/index', guestHidden: true },
  { icon: '◇', title: '门店订阅', note: '查看套餐与服务权益', tone: 'sand', path: '/pages/subscription/index', guestHidden: true },
]
const visibleQuickActions = computed(() => quickActions.filter(action => !action.guestHidden || !isGuest.value))

async function loadRecentItems() {
  const id = ++requestId
  recentItems.value = []
  recentImages.value = {}
  if (!visible || isGuest.value || !branchStore.currentBranch) {
    recentState.value = 'idle'
    return
  }
  recentState.value = 'loading'
  try {
    const response = await getWardrobeItems({ current_page: 1, per_page: 3 })
    if (id !== requestId || !visible)
      return
    recentItems.value = response.data
    recentState.value = 'ready'
    await Promise.all(response.data.map(async (item) => {
      if (!item.image_ref)
        return
      try {
        const image = await fetchPrivateImage(item.image_ref)
        if (id === requestId && visible)
          recentImages.value[item.id] = image
      }
      catch {
        // 图片不可用时保留衣物文字，图片可在详情中重试。
      }
    }))
  }
  catch {
    if (id === requestId && visible)
      recentState.value = 'error'
  }
}

watch(() => [tokenStore.validToken, branchStore.currentBranch?.id], () => {
  void loadRecentItems()
})
onShow(() => {
  visible = true
  void loadRecentItems()
})
onPullDownRefresh(async () => {
  try {
    await loadRecentItems()
  }
  finally {
    uni.stopPullDownRefresh()
  }
})
onHide(() => {
  visible = false
  requestId += 1
  recentItems.value = []
  recentImages.value = {}
})

function openAction(path: string) {
  uni.navigateTo({ url: path })
}

function openQuickAction(path: string) {
  if (!tokenStore.updateNowTime().hasLogin) {
    uni.reLaunch({
      url: '/pages/login/index',
      fail: () => uni.showToast({ title: '打开登录页失败，请重试', icon: 'none' }),
    })
    return
  }
  openAction(path)
}

function openWardrobe() {
  uni.switchTab({ url: '/pages/wardrobe/index' })
}

function openStoreStatus() {
  uni.navigateTo({ url: isGuest.value ? '/pages/login/index' : '/pages/membership/index' })
}
</script>

<template>
  <view class="home-page">
    <view class="store-context">
      <view class="store-copy">
        <text class="headline">你好，{{ displayName }}</text>
        <wd-cell
          class="store-picker"
          :title="branchStore.currentBranch?.name || '门店待确认'"
          :label="isGuest ? '浏览模式 · 登录后查看门店' : branchStore.currentBranch ? `当前门店 · ${branchStore.currentBranch.role === 'store_manager' ? '店长' : '员工'}` : '成员身份待核验'"
          is-link
          @click="openStoreStatus"
        />
      </view>
      <view class="avatar">
        {{ avatarInitial }}
      </view>
    </view>

    <view class="hero-card">
      <view class="hero-copy">
        <text class="hero-kicker">门店工作台</text>
        <text class="hero-title">从门店衣橱开始</text>
        <text class="hero-description">使用当前门店有权衣物生成真实搭配方案。</text>
        <wd-button class="hero-button" type="primary" size="small" round @click="openAction('/pages/outfit/editor')">
          开始搭配 ↗
        </wd-button>
      </view>
      <view class="hero-visual" aria-hidden="true">
        <view class="hero-orbit" />
        <text class="hero-visual-label">AI 搭配</text>
        <text class="hero-visual-note">按当前门店素材生成</text>
      </view>
    </view>

    <view class="section-heading">
      <text class="section-title">快捷入口</text>
      <text class="section-note">为顾客做点什么</text>
    </view>
    <wd-cell-group class="action-list">
      <wd-cell v-for="(action, index) in visibleQuickActions" :key="action.title" class="action-row" :title="action.title" :label="action.note" :border="index > 0" :center="true" :clickable="true" @click="openQuickAction(action.path)">
        <template #prefix>
          <view class="action-icon" :class="action.tone">
            {{ action.icon }}
          </view>
        </template>
        <template #suffix>
          <text class="action-arrow">↗</text>
        </template>
      </wd-cell>
    </wd-cell-group>

    <view class="section-heading recent-heading">
      <text class="section-title">门店新入衣橱</text>
      <text class="section-link" @click="openWardrobe">全部衣物 ↗</text>
    </view>
    <view v-if="recentState !== 'ready' || recentItems.length === 0" class="recent-empty">
      <text class="recent-empty-title">{{ isGuest ? '登录后查看门店衣物' : recentState === 'loading' ? '正在加载衣物…' : recentState === 'error' ? '衣物加载失败' : branchStore.currentBranch ? '门店还没有衣物' : '请先核验门店成员身份' }}</text>
      <text class="recent-empty-note">{{ recentState === 'error' ? '点击重试' : '只展示当前门店的真实记录' }}</text>
      <wd-button v-if="recentState === 'error'" size="small" variant="plain" @click="loadRecentItems">
        重试
      </wd-button>
    </view>
    <view v-else class="recent-empty">
      <wd-cell v-for="item in recentItems" :key="item.id" :title="item.category_label || item.category" :label="[item.subcategory_label || item.subcategory, item.color_label || item.color].filter(Boolean).join(' · ')" is-link @click="openAction(`/pages/wardrobe/detail?id=${item.id}`)">
        <template #prefix>
          <image v-if="recentImages[item.id]" :src="recentImages[item.id]" mode="aspectFill" class="mr-3 h-14 w-14 rounded" />
          <view v-else class="mr-3 h-14 w-14 flex items-center justify-center rounded bg-#f1f1f1 text-2xs text-#818a81">
            {{ item.image_ref ? '图片不可用' : '无图' }}
          </view>
        </template>
      </wd-cell>
    </view>
  </view>
</template>

<style scoped lang="scss">
.home-page {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-cell-bg: transparent;
  --wot-cell-padding: 0;
  --wot-cell-title-font-size: 26rpx;
  --wot-cell-label-font-size: 22rpx;
  --wot-cell-label-color: #8b948b;
  --wot-cell-arrow-color: #788078;
  padding: 28rpx 32rpx 150rpx;
  color: #232923;
  background: #f1f1f1;
  box-sizing: border-box;
}
.store-context {
  min-height: 86rpx;
  padding-bottom: 26rpx;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
}
.store-copy {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}
.store-picker {
  align-self: flex-start;
  width: auto;
  max-width: 100%;
  margin-top: 8rpx;
}
.store-picker :deep(.wd-cell__left) {
  flex: 0 1 auto;
}
.store-picker :deep(.wd-cell__right) {
  flex: none;
}
.avatar {
  flex: none;
  width: 68rpx;
  height: 68rpx;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: #e5e9df;
  color: #455448;
  font-size: 28rpx;
}
.headline {
  flex-basis: 100%;
  font-size: 40rpx;
  line-height: 1.35;
  font-weight: 650;
}
.hero-card {
  height: 292rpx;
  overflow: hidden;
  position: relative;
  border-radius: 22rpx;
  background: #dfe6dc;
  display: flex;
}
.hero-copy {
  z-index: 1;
  width: 56%;
  padding: 30rpx 0 26rpx 30rpx;
  display: flex;
  flex-direction: column;
}
.hero-kicker {
  color: #657565;
  font-size: 23rpx;
}
.hero-title {
  margin-top: 14rpx;
  font-size: 36rpx;
  font-weight: 650;
}
.hero-description {
  margin-top: 12rpx;
  color: #68756a;
  font-size: 25rpx;
  line-height: 1.5;
}
.hero-button {
  margin-top: auto;
  width: 214rpx;
  --wot-button-height-small: 33px;
  --wot-button-radius-main: 34rpx;
  --wot-button-font-size-small: 28rpx;
}
.hero-button text {
  font-size: 28rpx;
}
.hero-visual {
  position: absolute;
  inset: 0 0 0 53%;
  overflow: hidden;
  background: linear-gradient(145deg, #d8dfd4, #b4c0b1);
}
.hero-orbit {
  position: absolute;
  width: 210rpx;
  height: 210rpx;
  top: -34rpx;
  right: -42rpx;
  border-radius: 50%;
  background: #e9e5d8;
}
.hero-visual-label,
.hero-visual-note {
  position: absolute;
  left: 28rpx;
  color: #536653;
}
.hero-visual-label {
  top: 98rpx;
  font-size: 34rpx;
  font-weight: 650;
}
.hero-visual-note {
  top: 148rpx;
  font-size: 22rpx;
}
.section-heading {
  margin: 42rpx 2rpx 20rpx;
  display: flex;
  justify-content: space-between;
  align-items: baseline;
}
.section-title {
  font-size: 31rpx;
  font-weight: 650;
}
.section-note,
.section-link {
  color: #8b938b;
  font-size: 24rpx;
}
.section-link {
  color: #536d59;
}
.action-list {
  --wot-cell-bg: #fff;
  --wot-cell-bg-active: #f5f7f5;
  --wot-cell-padding: 20rpx 22rpx;
  --wot-cell-title-font-size: 29rpx;
  --wot-cell-title-color: #252b25;
  --wot-cell-label-font-size: 24rpx;
  --wot-cell-label-color: #9aa098;
  --wot-cell-border-color: #f0f1ec;
  overflow: hidden;
  border-radius: 18rpx;
}
.action-row {
  min-height: 126rpx;
}
.action-icon {
  width: 70rpx;
  height: 70rpx;
  margin-right: 20rpx;
  display: grid;
  place-items: center;
  border-radius: 20rpx;
  font-size: 34rpx;
}
.sage {
  background: #e7eee5;
  color: #54705b;
}
.rose {
  background: #f2e9e3;
  color: #ad7b67;
}
.sand {
  background: #f1eee3;
  color: #9b8658;
}
.action-arrow {
  font-size: 28rpx;
  color: #879187;
}
.recent-heading {
  margin-top: 42rpx;
}
.recent-empty {
  min-height: 220rpx;
  border-radius: 16rpx;
  background: #fff;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.recent-empty-title {
  font-size: 27rpx;
  color: #536751;
}
.recent-empty-note {
  margin-top: 12rpx;
  font-size: 23rpx;
  color: #9aa098;
}
</style>
