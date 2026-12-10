<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '门店服务', navigationBarBackgroundColor: '#f1f1f1' } })

function showPrototypeNotice() {
  uni.showToast({ title: '领取流程尚未接入', icon: 'none' })
}
</script>

<template>
  <view class="claim-page min-h-screen bg-[#f1f1f1] px-4 pb-24 pt-5 text-[#252b25]">
    <text class="block text-[23rpx] text-[#8a938a] tracking-wide">STORE SERVICE</text>
    <text class="mt-2 block text-[40rpx] font-semibold">领取门店搭配</text>
    <text class="mt-2 block text-[26rpx] text-[#818a81] leading-relaxed">这是员工分享链接或二维码打开的领取页面示意。</text>
    <view class="mt-7 overflow-hidden rounded-[18rpx] bg-white">
      <view class="h-[260rpx] center bg-[#dfe6dc] text-[84rpx] text-[#536751]">
        ✦
      </view>
      <view class="p-5">
        <text class="block text-[22rpx] text-[#68756a]">门店服务预览 · 示意</text><text class="mt-2 block text-[32rpx] font-semibold">一套为你挑选的造型</text><text class="mt-2 block text-[25rpx] text-[#818a81] leading-relaxed">搭配方案、单品与服务说明将显示在这里。</text>
      </view>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-5">
      <text class="block text-[29rpx] font-semibold">领取后可查看</text><text class="mt-3 block text-[25rpx] text-[#818a81] leading-relaxed">门店搭配建议 · 所用单品 · 服务记录</text>
    </view>
    <wd-button class="claim-button mt-7 w-full" type="primary" size="large" round @click="showPrototypeNotice">
      领取搭配（演示）
    </wd-button>
    <text class="mt-4 block text-center text-[22rpx] text-[#9aa39a]">此页仅展示领取流程骨架，不处理真实分享链接或二维码</text>
  </view>
</template>

<style scoped lang="scss">
.claim-button {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
}
</style>
