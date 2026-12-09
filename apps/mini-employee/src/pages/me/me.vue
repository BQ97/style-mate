<script setup lang="ts">
import { useBranchStore } from '@/store'

definePage({ style: { navigationBarTitleText: '个人' } })
const menus = ['员工管理', '服务记录', '使用帮助', '隐私说明']
const branchStore = useBranchStore()

function handleMenu(menu: string) {
  uni.showToast({ title: menu + '暂未开放', icon: 'none' })
}

function handleLogout() {
  uni.showToast({ title: '退出登录暂未开放', icon: 'none' })
}
</script>

<template>
  <view class="me-page">
    <view class="account-card">
      <view class="profile" @click="handleMenu('个人资料')">
        <view class="avatar">林</view>
        <view class="profile-copy">
          <text class="name">林岚</text>
          <text class="role">{{ branchStore.currentBranch.name }} · 搭配师</text>
        </view>
        <text class="arrow">›</text>
      </view>
      <wd-cell title="门店服务订阅" value="当前可用（模拟）" is-link border center @click="handleMenu('门店服务订阅')" />
    </view>
    <view class="menu-list">
      <wd-cell v-for="(menu, index) in menus" :key="menu" :title="menu" :border="index > 0" is-link center @click="handleMenu(menu)" />
    </view>
    <view class="logout">
      <wd-button type="danger" variant="plain" size="large" block :round="false" @click="handleLogout">退出登录</wd-button>
    </view>
  </view>
</template>

<style scoped lang="scss">
.me-page {
  --wot-cell-bg: #fff;
  --wot-cell-bg-active: #f5f7f5;
  --wot-cell-title-color: #252b25;
  --wot-cell-value-color: #68756a;
  --wot-cell-arrow-color: #98a098;
  --wot-cell-border-color: #eef1ee;
  --wot-cell-padding: 28rpx 24rpx;
  --wot-cell-title-font-size: 28rpx;
  --wot-cell-value-font-size: 24rpx;
  --wot-button-danger-color: #68756a;
  --wot-button-danger-color-active: #536157;
  --wot-button-danger-plain-bg: #fff;
  --wot-button-danger-plain-border: #d6dbd6;
  --wot-button-danger-plain-bg-active: #f5f7f5;
  --wot-button-danger-plain-border-active: #bac2ba;
  --wot-button-height-large: 48px;
  --wot-button-radius-main: 18rpx;
  min-height: 100vh; padding: 34rpx 32rpx 150rpx; background: #f1f1f1; color: #252b25; box-sizing: border-box;
}
.account-card, .menu-list { overflow: hidden; border: 1px solid #e9ede9; border-radius: 18rpx; background: #fff; }
.profile { min-height: 144rpx; padding: 0 24rpx; display: flex; align-items: center; gap: 20rpx; }
.avatar { flex: none; width: 82rpx; height: 82rpx; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #e5e9df; color: #455448; font-size: 32rpx; }
.profile-copy { display: flex; flex: 1; flex-direction: column; gap: 10rpx; }
.name { font-size: 32rpx; font-weight: 600; }
.role { font-size: 24rpx; color: #68756a; }
.arrow { font-size: 38rpx; color: #98a098; }
.menu-list { margin-top: 28rpx; }
.logout { margin-top: 38rpx; }
</style>
