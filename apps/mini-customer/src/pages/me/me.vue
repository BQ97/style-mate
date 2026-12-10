<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '我的', navigationBarBackgroundColor: '#f1f1f1' } })

const menus = [
  { title: '我的搭配', note: '个人搭配和门店推荐', path: '/pages/outfit/index' },
  { title: '门店服务', note: '查看已领取的搭配', path: '/pages/service/index' },
]

function showPrototypeNotice() {
  uni.showToast({ title: '页面骨架，暂未接入账号', icon: 'none' })
}

function openMenu(path: string) {
  uni.navigateTo({ url: path })
}
</script>

<template>
  <view class="me-page min-h-screen bg-[#f1f1f1] px-4 pb-24 pt-5 text-[#252b25]">
    <view class="overflow-hidden border border-[#e9ede9] rounded-[18rpx] bg-white">
      <view class="min-h-[144rpx] flex items-center gap-3 px-3" @click="showPrototypeNotice">
        <view class="h-[82rpx] w-[82rpx] center rounded-full bg-[#e5e9df] text-[32rpx] text-[#455448]">
          我
        </view>
        <view class="flex flex-1 flex-col gap-2">
          <text class="text-[32rpx] font-semibold">衣橱主人</text><text class="text-[24rpx] text-[#68756a]">个人资料 · 页面示例</text>
        </view>
        <text class="text-[38rpx] text-[#98a098]">›</text>
      </view>
    </view>

    <view class="menu-list mt-4 overflow-hidden border border-[#e9ede9] rounded-[18rpx] bg-white">
      <wd-cell v-for="(menu, index) in menus" :key="menu.title" :title="menu.title" :label="menu.note" :border="index > 0" is-link center @click="openMenu(menu.path)" />
    </view>
    <view class="menu-list mt-4 overflow-hidden border border-[#e9ede9] rounded-[18rpx] bg-white">
      <wd-cell title="使用帮助" is-link center @click="showPrototypeNotice" />
      <wd-cell title="隐私说明" is-link center border @click="showPrototypeNotice" />
    </view>
    <text class="mt-6 block text-center text-[22rpx] text-[#9aa39a]">当前为页面骨架，个人信息和服务记录均未接入</text>
  </view>
</template>

<style scoped lang="scss">
.menu-list {
  --wot-cell-bg: #fff;
  --wot-cell-bg-active: #f5f7f5;
  --wot-cell-title-color: #252b25;
  --wot-cell-label-color: #929b92;
  --wot-cell-border-color: #eef1ee;
  --wot-cell-padding: 28rpx 24rpx;
  --wot-cell-title-font-size: 28rpx;
  --wot-cell-label-font-size: 23rpx;
}
</style>
