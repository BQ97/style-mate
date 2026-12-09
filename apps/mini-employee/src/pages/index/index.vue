<script setup lang="ts">
import { useBranchStore } from '@/store'

defineOptions({ name: 'EmployeeHome' })

definePage({
  type: 'home',
  style: {
    navigationBarTitleText: '穿搭伴侣',
  },
})

const quickActions = [
  { icon: '✦', title: 'AI 搭配', note: '从门店衣物开始', tone: 'sage', path: '/pages/outfit/editor' },
  { icon: '◉', title: '虚拟试穿', note: '查看上身效果', tone: 'rose', path: '/pages/outfit/editor?mode=try-on' },
  { icon: '＋', title: '添加衣物', note: '拍照或手动录入', tone: 'sand', path: '/pages/wardrobe/add' },
]
const branchStore = useBranchStore()
const storeOptions = branchStore.branches.map(branch => ({ label: branch.name, value: branch.id }))
const storePickerVisible = ref(false)
const selectedBranch = computed({
  get: () => [branchStore.currentBranch.id],
  set: (values: string[]) => {
    const id = values[0]
    if (id) {
      branchStore.setCurrentBranch(id)
    }
  },
})

const recentItems = [
  { name: '亚麻混纺衬衫', meta: '上装 · 米白', price: '¥ 329', color: 'shirt' },
  { name: '直筒西装长裤', meta: '下装 · 炭灰', price: '¥ 459', color: 'trouser' },
]

function openAction(path: string) {
  uni.navigateTo({ url: path })
}

function openWardrobe() {
  uni.switchTab({ url: '/pages/wardrobe/index' })
}
</script>

<template>
  <view class="home-page">
    <view class="store-context">
      <view class="store-copy">
        <text class="headline">你好，林岚</text>
        <wd-cell
          class="store-picker"
          :title="branchStore.currentBranch.name"
          label="当前门店 · 点击切换"
          is-link
          @click="storePickerVisible = true"
        />
      </view>
      <view class="avatar">林</view>
    </view>

    <view class="hero-card">
      <view class="hero-copy">
        <text class="hero-kicker">门店工作台</text>
        <text class="hero-title">今日搭配灵感</text>
        <text class="hero-description">用店内好物，快速组合一套完整造型。</text>
        <wd-button class="hero-button" type="primary" size="small" round @click="openAction('/pages/outfit/editor')">
          开始搭配 <text>↗</text>
        </wd-button>
      </view>
      <view class="hero-visual">
        <view class="sun-disc" />
        <view class="hanger">⌁</view>
        <view class="coat-shape" />
        <view class="hero-caption">店内精选 / 12</view>
      </view>
    </view>

    <view class="section-heading">
      <text class="section-title">快捷入口</text>
      <text class="section-note">为顾客做点什么</text>
    </view>
    <wd-cell-group class="action-list">
      <wd-cell
        v-for="(action, index) in quickActions"
        :key="action.title"
        class="action-row"
        :title="action.title"
        :label="action.note"
        :border="index > 0"
        :center="true"
        :clickable="true"
        @click="openAction(action.path)"
      >
        <template #prefix>
          <view class="action-icon" :class="action.tone">{{ action.icon }}</view>
        </template>
        <template #suffix>
          <text class="action-arrow">↗</text>
        </template>
      </wd-cell>
    </wd-cell-group>

    <view class="section-heading recent-heading">
      <text class="section-title">门店新入衣橱</text>
      <text class="section-link" @click="openWardrobe">全部衣物　↗</text>
    </view>
    <view class="item-grid">
      <view v-for="item in recentItems" :key="item.name" class="item-card">
        <view class="item-image" :class="item.color">
          <view class="garment" />
          <text class="mock-label">示意图</text>
        </view>
        <text class="item-name">{{ item.name }}</text>
        <text class="item-meta">{{ item.meta }}</text>
        <text class="item-price">{{ item.price }}</text>
      </view>
    </view>

    <view class="sync-line"><view class="sync-dot" /> 商品信息更新于 10:24</view>
    <wd-picker
      v-model="selectedBranch"
      v-model:visible="storePickerVisible"
      :columns="storeOptions"
      title="切换门店"
    />
  </view>
</template>

<style scoped lang="scss">
.home-page { --wot-button-primary-bg: #435b49; --wot-button-primary-bg-active: #354a38; --wot-cell-bg: transparent; --wot-cell-padding: 0; --wot-cell-title-font-size: 26rpx; --wot-cell-label-font-size: 22rpx; --wot-cell-label-color: #8b948b; --wot-cell-arrow-color: #788078; min-height: 100vh; padding: 28rpx 32rpx 150rpx; color: #232923; background: #f1f1f1; box-sizing: border-box; }
.store-context {
  min-height: 86rpx;
  padding-bottom: 26rpx;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
}
.store-copy { display: flex; flex: 1; flex-direction: column; min-width: 0; }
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
.headline { flex-basis: 100%; font-size: 40rpx; line-height: 1.35; font-weight: 650; }
.hero-card { height: 292rpx; overflow: hidden; position: relative; border-radius: 22rpx; background: #dfe6dc; display: flex; }.hero-copy { z-index: 1; width: 56%; padding: 30rpx 0 26rpx 30rpx; display: flex; flex-direction: column; }.hero-kicker { color: #657565; font-size: 23rpx; }.hero-title { margin-top: 14rpx; font-size: 36rpx; font-weight: 650; }.hero-description { margin-top: 12rpx; color: #68756a; font-size: 25rpx; line-height: 1.5; }.hero-button { margin-top: auto; width: 214rpx; --wot-button-height-small: 33px; --wot-button-radius-main: 34rpx; --wot-button-font-size-small: 28rpx; }.hero-button text { font-size: 28rpx; }.hero-visual { position: absolute; inset: 0 0 0 53%; overflow: hidden; background: linear-gradient(145deg,#d8dfd4,#b4c0b1); }.sun-disc { position: absolute; width: 210rpx; height: 210rpx; top: -34rpx; right: -42rpx; border-radius: 50%; background: #e9e5d8; }.hanger { position: absolute; z-index: 2; top: 8rpx; left: 92rpx; color: #536653; font-size: 78rpx; transform: rotate(90deg); }.coat-shape { position: absolute; top: 68rpx; right: 46rpx; width: 150rpx; height: 214rpx; background: linear-gradient(110deg,#f4f1e8,#d8d3c6); clip-path: polygon(34% 0,66% 0,100% 25%,83% 40%,74% 33%,78% 100%,22% 100%,26% 33%,17% 40%,0 25%); filter: drop-shadow(8rpx 10rpx 14rpx #7b877c44); }.hero-caption { position: absolute; right: 20rpx; bottom: 18rpx; color: #f5f6f1; font-size: 21rpx; letter-spacing: 1rpx; }
.section-heading { margin: 42rpx 2rpx 20rpx; display: flex; justify-content: space-between; align-items: baseline; }.section-title { font-size: 31rpx; font-weight: 650; }.section-note,.section-link { color: #8b938b; font-size: 24rpx; }.section-link { color: #536d59; }
.action-list { --wot-cell-bg:#fff; --wot-cell-bg-active:#f5f7f5; --wot-cell-padding:20rpx 22rpx; --wot-cell-title-font-size:29rpx; --wot-cell-title-color:#252b25; --wot-cell-label-font-size:24rpx; --wot-cell-label-color:#9aa098; --wot-cell-border-color:#f0f1ec; overflow:hidden; border-radius:18rpx; }.action-row { min-height:126rpx; }.action-icon { width:70rpx; height:70rpx; margin-right:20rpx; display:grid; place-items:center; border-radius:20rpx; font-size:34rpx; }.sage { background:#e7eee5; color:#54705b; }.rose { background:#f2e9e3; color:#ad7b67; }.sand { background:#f1eee3; color:#9b8658; }.action-arrow { font-size:28rpx; color:#879187; }
.recent-heading { margin-top: 42rpx; }.item-grid { display:grid; grid-template-columns:1fr 1fr; gap:18rpx; }.item-card { min-width:0; }.item-image { height:260rpx; border-radius:16rpx; position:relative; overflow:hidden; display:flex; align-items:center; justify-content:center; }.shirt { background:#e8e5dc; }.trouser { background:#e1e4df; }.garment { width:124rpx; height:170rpx; background:linear-gradient(110deg,#faf8f1,#d4d0c4); clip-path:polygon(30% 0,70% 0,100% 20%,84% 39%,75% 31%,78% 100%,22% 100%,25% 31%,16% 39%,0 20%); }.trouser .garment { width:126rpx; height:175rpx; background:linear-gradient(90deg,#656e68,#929990); clip-path:polygon(17% 0,83% 0,78% 42%,68% 100%,51% 100%,49% 47%,32% 100%,13% 100%,22% 42%); }.mock-label { position:absolute; right:12rpx; bottom:10rpx; color:#8a9088; font-size:21rpx; }.item-name,.item-meta,.item-price { display:block; }.item-name { margin-top:15rpx; font-size:27rpx; }.item-meta { margin-top:7rpx; color:#8c948c; font-size:23rpx; }.item-price { margin-top:9rpx; color:#506451; font-size:25rpx; font-weight:600; }.sync-line { margin-top:34rpx; text-align:center; color:#9ba19a; font-size:22rpx; }.sync-dot { display:inline-block; width:10rpx; height:10rpx; border-radius:50%; margin-right:8rpx; background:#8ba28b; }
</style>
