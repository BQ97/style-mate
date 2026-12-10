<script setup lang="ts">
import { sampleLooks } from '@/mock/customer'

definePage({ style: { navigationBarTitleText: '我的搭配', navigationBarBackgroundColor: '#f1f1f1' } })

function openEditor() {
  uni.navigateTo({ url: '/pages/outfit/editor' })
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] px-4 pb-24 pt-5 text-[#252b25]">
    <text class="block text-[23rpx] text-[#8a938a] tracking-wide">MY LOOKS</text>
    <text class="mt-2 block text-[40rpx] font-semibold">我的搭配灵感</text>
    <text class="mt-2 block text-[26rpx] text-[#818a81]">自己搭的造型和门店推荐，都在这里。</text>
    <view class="mt-6 flex flex-col gap-3">
      <view v-for="look in sampleLooks" :key="look.id" class="flex overflow-hidden rounded-[18rpx] bg-white">
        <view class="h-[180rpx] w-[180rpx] center shrink-0 bg-[#dfe6dc] text-[58rpx] text-[#526b57]">
          ✦
        </view>
        <view class="flex flex-1 flex-col justify-center gap-2 px-4">
          <text class="text-[29rpx] font-semibold">{{ look.title }}</text><text class="text-[23rpx] text-[#68756a]">{{ look.scene }} · {{ look.pieces }} 件单品</text><text class="text-[22rpx] text-[#9aa39a]">{{ look.source }} · 示例</text>
        </view>
      </view>
    </view>
    <wd-button class="create-button mt-7 w-full" type="primary" size="large" round @click="openEditor">
      ＋ 创建新搭配
    </wd-button>
    <text class="mt-4 block text-center text-[22rpx] text-[#9aa39a]">示例卡片暂不对应真实搭配记录</text>
  </view>
</template>

<style scoped lang="scss">
.create-button {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
}
</style>
