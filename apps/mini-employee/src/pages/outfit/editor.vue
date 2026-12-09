<script setup lang="ts">
definePage({ style: { navigationBarTitleText: 'AI 搭配' } })

const scenes = ['通勤', '周末', '约会', '门店推荐']
const selectedScene = ref('通勤')
const selectedPieces = ['亚麻混纺衬衫', '直筒西装长裤']
const isTryOn = ref(false)

onLoad((query) => {
  isTryOn.value = query?.mode === 'try-on'
  if (isTryOn.value) {
    uni.setNavigationBarTitle({ title: '虚拟试穿' })
  }
})

function generateLook() {
  uni.showToast({ title: '搭配方案已生成', icon: 'success' })
}

function openWardrobe() {
  uni.switchTab({ url: '/pages/wardrobe/index' })
}
</script>

<template>
  <view class="outfit-page">
    <view class="intro">
      <text class="eyebrow">{{ isTryOn ? 'VIRTUAL TRY-ON' : 'AI STYLING' }}</text>
      <text class="title">{{ isTryOn ? '先搭配，再看上身效果' : '为顾客搭一套合适的造型' }}</text>
      <text class="desc">{{ isTryOn ? '选择店内单品，快速生成一套虚拟试穿预览。' : '选择场景和店内单品，快速得到一套搭配建议。' }}</text>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">使用场景</text><text class="panel-note">先确定穿着气质</text>
      </view>
      <view class="scene-list">
        <text v-for="scene in scenes" :key="scene" class="scene" :class="{ active: selectedScene === scene }" @click="selectedScene = scene">{{ scene }}</text>
      </view>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">已选单品</text><text class="panel-note">{{ selectedPieces.length }} 件</text>
      </view>
      <view class="piece-list">
        <view v-for="piece in selectedPieces" :key="piece" class="piece-row">
          <view class="piece-thumb">
            <view class="piece-shape" />
          </view><text class="piece-name">{{ piece }}</text><text class="piece-remove">×</text>
        </view>
      </view>
      <view class="add-piece" @click="openWardrobe">
        ＋ 从门店衣橱添加
      </view>
    </view>

    <view class="result-card">
      <view class="result-visual">
        <view class="result-sun" /><view class="result-coat" />
      </view>
      <view class="result-copy">
        <text class="result-label">推荐方向 · {{ selectedScene }}</text><text class="result-title">轻松、利落、适合今天</text><text class="result-desc">用低饱和色做层次，让整体看起来更清爽。</text>
      </view>
    </view>

    <wd-button class="generate-button" type="primary" size="large" round @click="generateLook">
      {{ isTryOn ? '生成试穿预览 ↗' : '生成搭配方案 ↗' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.outfit-page {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  min-height: 100vh;
  padding: 34rpx 32rpx 170rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
}
.intro {
  display: flex;
  flex-direction: column;
}
.eyebrow {
  font-size: 23rpx;
  color: #8a938a;
  letter-spacing: 2rpx;
}
.title {
  margin-top: 14rpx;
  font-size: 40rpx;
  line-height: 1.3;
  font-weight: 650;
}
.desc {
  margin-top: 12rpx;
  font-size: 26rpx;
  line-height: 1.5;
  color: #818a81;
}
.panel {
  margin-top: 28rpx;
  padding: 26rpx 24rpx;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
}
.panel-title {
  font-size: 29rpx;
  font-weight: 650;
}
.panel-note {
  font-size: 23rpx;
  color: #929b92;
}
.scene-list {
  display: flex;
  gap: 16rpx;
  margin-top: 22rpx;
  overflow-x: auto;
}
.scene {
  padding: 16rpx 24rpx;
  border-radius: 30rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 25rpx;
}
.scene.active {
  background: #e2ebe1;
  color: #46624d;
  font-weight: 600;
}
.piece-list {
  margin-top: 18rpx;
}
.piece-row {
  display: flex;
  align-items: center;
  min-height: 88rpx;
  border-bottom: 1rpx solid #f0f1ec;
}
.piece-thumb {
  width: 58rpx;
  height: 58rpx;
  border-radius: 14rpx;
  background: #e8e5dc;
  display: grid;
  place-items: center;
}
.piece-shape {
  width: 28rpx;
  height: 40rpx;
  background: #d4d0c4;
  clip-path: polygon(30% 0, 70% 0, 100% 20%, 82% 38%, 74% 31%, 78% 100%, 22% 100%, 26% 31%, 18% 38%, 0 20%);
}
.piece-name {
  flex: 1;
  margin-left: 18rpx;
  font-size: 27rpx;
}
.piece-remove {
  font-size: 34rpx;
  color: #a0a79f;
}
.add-piece {
  padding-top: 22rpx;
  color: #52705a;
  font-size: 26rpx;
}
.result-card {
  display: flex;
  overflow: hidden;
  margin-top: 28rpx;
  border-radius: 18rpx;
  background: #dfe6dc;
}
.result-visual {
  position: relative;
  width: 44%;
  min-height: 230rpx;
  background: linear-gradient(145deg, #d8dfd4, #b4c0b1);
  overflow: hidden;
}
.result-sun {
  position: absolute;
  width: 170rpx;
  height: 170rpx;
  top: -38rpx;
  right: -42rpx;
  border-radius: 50%;
  background: #e9e5d8;
}
.result-coat {
  position: absolute;
  top: 52rpx;
  left: 72rpx;
  width: 112rpx;
  height: 154rpx;
  background: #f1eee4;
  clip-path: polygon(34% 0, 66% 0, 100% 25%, 83% 40%, 74% 33%, 78% 100%, 22% 100%, 26% 33%, 17% 40%, 0 25%);
}
.result-copy {
  flex: 1;
  padding: 28rpx 24rpx;
  display: flex;
  flex-direction: column;
}
.result-label {
  font-size: 23rpx;
  color: #657565;
}
.result-title {
  margin-top: 18rpx;
  font-size: 30rpx;
  font-weight: 650;
  line-height: 1.35;
}
.result-desc {
  margin-top: 12rpx;
  font-size: 24rpx;
  line-height: 1.5;
  color: #68756a;
}
.generate-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  bottom: calc(66px + env(safe-area-inset-bottom));
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
</style>
