<script setup lang="ts">
defineOptions({ name: 'EmployeeHome' })

definePage({
  type: 'home',
  style: {
    navigationStyle: 'custom',
    navigationBarTitleText: 'Style Mate',
  },
})

const quickActions = [
  { icon: '✦', title: 'AI 搭配', note: '从门店衣物开始', tone: 'sage' },
  { icon: '◉', title: '虚拟试穿', note: '查看上身效果', tone: 'rose' },
  { icon: '＋', title: '添加衣物', note: '拍照或手动录入', tone: 'sand' },
]

const recentItems = [
  { name: '亚麻混纺衬衫', meta: '上装 · 米白', price: '¥ 329', color: 'shirt' },
  { name: '直筒西装长裤', meta: '下装 · 炭灰', price: '¥ 459', color: 'trouser' },
]
</script>

<template>
  <view class="home-page">
    <view class="topbar">
      <view class="brand-mark">S<span>M</span></view>
      <view class="store-switch">
        <text class="store-name">栖木 · 淮海店</text>
        <text class="chevron">⌄</text>
      </view>
      <view class="avatar">林</view>
    </view>

    <view class="greeting">
      <text class="eyebrow">MONDAY, 09 DEC</text>
      <text class="headline">把好搭配，<text class="headline-light">变成好服务。</text></text>
      <text class="subline">下午好，林岚。今天也从一件衣服开始。</text>
    </view>

    <view class="hero-card">
      <view class="hero-copy">
        <text class="hero-kicker">门店工作台</text>
        <text class="hero-title">今日搭配灵感</text>
        <text class="hero-description">用店内好物，快速组合一套完整造型。</text>
        <view class="hero-button" @click="uni.navigateTo({ url: '/pages/outfit/editor' })">
          开始搭配 <text>↗</text>
        </view>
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
    <view class="action-list">
      <view v-for="action in quickActions" :key="action.title" class="action-row" @click="uni.navigateTo({ url: action.title === '添加衣物' ? '/pages/wardrobe/add' : '/pages/outfit/editor' })">
        <view class="action-icon" :class="action.tone">{{ action.icon }}</view>
        <view class="action-copy">
          <text class="action-title">{{ action.title }}</text>
          <text class="action-note">{{ action.note }}</text>
        </view>
        <text class="action-arrow">↗</text>
      </view>
    </view>

    <view class="section-heading recent-heading">
      <text class="section-title">门店新入衣橱</text>
      <text class="section-link" @click="uni.switchTab({ url: '/pages/wardrobe/index' })">全部衣物　↗</text>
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
  </view>
</template>

<style scoped lang="scss">
.home-page { min-height: 100vh; padding: 0 36rpx 56rpx; color: #232923; background: #f7f7f2; box-sizing: border-box; }
.topbar { height: 100rpx; padding-top: 22rpx; display: flex; align-items: center; justify-content: space-between; }
.brand-mark { font-size: 30rpx; font-weight: 800; letter-spacing: -4rpx; color: #405847; }.brand-mark span { color: #bd8660; }
.store-switch { display: flex; align-items: center; gap: 12rpx; margin-left: 36rpx; flex: 1; }.store-name { font-size: 25rpx; font-weight: 600; }.chevron { color: #788078; font-size: 28rpx; }
.avatar { width: 58rpx; height: 58rpx; border-radius: 50%; display: grid; place-items: center; background: #e5e9df; color: #455448; font-size: 24rpx; }
.greeting { padding: 46rpx 0 32rpx; display: flex; flex-direction: column; }.eyebrow { color: #8b948b; font-size: 18rpx; letter-spacing: 2rpx; }.headline { margin-top: 18rpx; font-size: 42rpx; line-height: 1.35; font-weight: 650; letter-spacing: -1rpx; }.headline-light { color: #708171; font-weight: 400; }.subline { margin-top: 14rpx; color: #818981; font-size: 23rpx; }
.hero-card { height: 330rpx; overflow: hidden; position: relative; border-radius: 22rpx; background: #dfe6dc; display: flex; }.hero-copy { z-index: 1; width: 56%; padding: 34rpx 0 28rpx 30rpx; display: flex; flex-direction: column; }.hero-kicker { color: #657565; font-size: 19rpx; }.hero-title { margin-top: 16rpx; font-size: 34rpx; font-weight: 650; }.hero-description { margin-top: 12rpx; color: #68756a; font-size: 20rpx; line-height: 1.6; }.hero-button { margin-top: auto; width: 190rpx; height: 58rpx; border-radius: 32rpx; background: #425a48; color: white; display: flex; align-items: center; justify-content: center; gap: 18rpx; font-size: 21rpx; }.hero-button text { font-size: 24rpx; }.hero-visual { position: absolute; inset: 0 0 0 53%; overflow: hidden; background: linear-gradient(145deg,#d8dfd4,#b4c0b1); }.sun-disc { position: absolute; width: 230rpx; height: 230rpx; top: -32rpx; right: -32rpx; border-radius: 50%; background: #e9e5d8; }.hanger { position: absolute; z-index: 2; top: 15rpx; left: 118rpx; color: #536653; font-size: 90rpx; transform: rotate(90deg); }.coat-shape { position: absolute; top: 78rpx; right: 56rpx; width: 176rpx; height: 245rpx; background: linear-gradient(110deg,#f4f1e8,#d8d3c6); clip-path: polygon(34% 0,66% 0,100% 25%,83% 40%,74% 33%,78% 100%,22% 100%,26% 33%,17% 40%,0 25%); filter: drop-shadow(8rpx 10rpx 14rpx #7b877c44); }.hero-caption { position: absolute; right: 20rpx; bottom: 18rpx; color: #f5f6f1; font-size: 16rpx; letter-spacing: 1rpx; }
.section-heading { margin: 42rpx 2rpx 20rpx; display: flex; justify-content: space-between; align-items: baseline; }.section-title { font-size: 28rpx; font-weight: 650; }.section-note,.section-link { color: #8b938b; font-size: 19rpx; }.section-link { color: #536d59; }
.action-list { background: #fff; border-radius: 18rpx; padding: 0 22rpx; }.action-row { min-height: 112rpx; display: flex; align-items: center; border-bottom: 1rpx solid #f0f1ec; }.action-row:last-child { border-bottom: 0; }.action-icon { width: 62rpx; height: 62rpx; display: grid; place-items: center; border-radius: 18rpx; font-size: 30rpx; }.sage { background:#e7eee5; color:#54705b; }.rose { background:#f2e9e3; color:#ad7b67; }.sand { background:#f1eee3; color:#9b8658; }.action-copy { display:flex; flex:1; flex-direction:column; margin-left:20rpx; gap:7rpx; }.action-title { font-size:24rpx; font-weight:600; }.action-note { color:#9aa098; font-size:18rpx; }.action-arrow { font-size:25rpx; color:#879187; }
.recent-heading { margin-top: 42rpx; }.item-grid { display:grid; grid-template-columns:1fr 1fr; gap:18rpx; }.item-card { min-width:0; }.item-image { height:260rpx; border-radius:16rpx; position:relative; overflow:hidden; display:flex; align-items:center; justify-content:center; }.shirt { background:#e8e5dc; }.trouser { background:#e1e4df; }.garment { width:124rpx; height:170rpx; background:linear-gradient(110deg,#faf8f1,#d4d0c4); clip-path:polygon(30% 0,70% 0,100% 20%,84% 39%,75% 31%,78% 100%,22% 100%,25% 31%,16% 39%,0 20%); }.trouser .garment { width:126rpx; height:175rpx; background:linear-gradient(90deg,#656e68,#929990); clip-path:polygon(17% 0,83% 0,78% 42%,68% 100%,51% 100%,49% 47%,32% 100%,13% 100%,22% 42%); }.mock-label { position:absolute; right:12rpx; bottom:10rpx; color:#8a9088; font-size:15rpx; }.item-name,.item-meta,.item-price { display:block; }.item-name { margin-top:15rpx; font-size:22rpx; }.item-meta { margin-top:7rpx; color:#8c948c; font-size:18rpx; }.item-price { margin-top:9rpx; color:#506451; font-size:20rpx; font-weight:600; }.sync-line { margin-top:34rpx; text-align:center; color:#9ba19a; font-size:17rpx; }.sync-dot { display:inline-block; width:10rpx; height:10rpx; border-radius:50%; margin-right:8rpx; background:#8ba28b; }
</style>
