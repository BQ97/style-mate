<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '门店服务', navigationBarBackgroundColor: '#f1f1f1' } })

function openClaimPreview() {
  uni.navigateTo({ url: '/pages/service/claim' })
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] px-4 pb-24 pt-5 text-[#252b25]">
    <text class="block text-[23rpx] text-[#8a938a] tracking-wide">STORE SERVICES</text>
    <text class="mt-2 block text-[40rpx] font-semibold">我的门店服务</text>
    <text class="mt-2 block text-[26rpx] text-[#818a81]">员工为你准备的搭配，领取后会在这里留存。</text>
    <view class="mt-6 rounded-[18rpx] bg-white p-5">
      <view class="mb-3 flex items-center gap-2">
        <view class="h-[12rpx] w-[12rpx] rounded-full bg-[#8ba28b]" /><text class="text-[23rpx] text-[#68756a]">门店搭配 · 展示示例</text>
      </view>
      <text class="block text-[30rpx] font-semibold">周末的温柔层次</text>
      <text class="mt-2 block text-[24rpx] text-[#8c948c]">3 件单品 · 搭配建议与服务说明</text>
    </view>
    <view class="mt-5 rounded-[18rpx] bg-[#e7eee5] p-5">
      <text class="block text-[29rpx] font-semibold">怎样领取新搭配？</text>
      <text class="mt-2 block text-[25rpx] text-[#68756a] leading-relaxed">打开员工分享的链接，或扫描员工提供的二维码，进入领取页面。</text>
      <text class="mt-4 block text-[25rpx] text-[#46624d]" @click="openClaimPreview">查看领取页面示意 ↗</text>
    </view>
    <text class="mt-5 block text-center text-[22rpx] text-[#9aa39a]">当前为示例数据，服务记录尚未接入</text>
  </view>
</template>
