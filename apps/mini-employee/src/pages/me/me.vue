<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '我的' } })
const menus = ['员工管理', '门店订阅', '服务记录', '使用帮助', '隐私说明']
</script>

<template>
  <view class="me-page">
    <view class="profile"><view class="avatar">林</view><view><text class="name">林岚</text><text class="role">栖木 · 淮海店　搭配师</text></view><text class="arrow">›</text></view>
    <view class="subscription"><view><text class="sub-title">门店服务订阅</text><text class="sub-state">当前可用 · 模拟状态</text></view><text class="arrow light">›</text></view>
    <view class="menu-list"><view v-for="menu in menus" :key="menu" class="menu-row"><text>{{ menu }}</text><text class="arrow">›</text></view></view>
    <text class="logout">退出登录</text>
  </view>
</template>

<style scoped lang="scss">
.me-page{min-height:100vh;padding:46rpx 34rpx;background:#f7f7f2;color:#252b25;box-sizing:border-box}.profile{height:148rpx;padding:0 22rpx;display:flex;align-items:center;gap:20rpx;background:white;border-radius:18rpx}.avatar{width:76rpx;height:76rpx;display:grid;place-items:center;border-radius:50%;background:#e5e9df;color:#455448;font-size:30rpx}.profile>view:nth-child(2){display:flex;flex:1;flex-direction:column;gap:10rpx}.name{font-size:27rpx;font-weight:600}.role{font-size:19rpx;color:#8c948c}.arrow{font-size:36rpx;color:#98a098}.subscription{margin-top:22rpx;padding:26rpx 24rpx;border-radius:18rpx;background:#4b624f;color:white;display:flex;justify-content:space-between;align-items:center}.subscription view{display:flex;flex-direction:column;gap:10rpx}.sub-title{font-size:23rpx}.sub-state{font-size:19rpx;color:#d5e0d4}.light{color:#d5e0d4}.menu-list{margin-top:28rpx;padding:0 22rpx;background:white;border-radius:18rpx}.menu-row{height:94rpx;display:flex;align-items:center;justify-content:space-between;border-bottom:1rpx solid #f0f1ec;font-size:22rpx}.menu-row:last-child{border-bottom:0}.logout{display:block;text-align:center;margin-top:38rpx;color:#8d948d;font-size:21rpx}
</style>
