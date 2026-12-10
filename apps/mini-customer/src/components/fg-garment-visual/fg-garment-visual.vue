<script setup lang="ts">
import type { Garment } from '@/mock/customer'

defineProps<{
  tone: Garment['tone']
  shape: Garment['shape']
  compact?: boolean
}>()
</script>

<template>
  <view class="visual relative center overflow-hidden rounded-[16rpx]" :class="[tone, { compact }]">
    <view class="garment" :class="shape" />
    <text class="absolute bottom-2 right-2 text-[21rpx] text-[#858c84]">示意图</text>
  </view>
</template>

<style scoped lang="scss">
.visual {
  height: 290rpx;
}
.visual.compact {
  height: 260rpx;
}
.linen {
  background: #e8e5dc;
}
.slate {
  background: #e1e4df;
}
.olive {
  background: #e0e6df;
}
.brown {
  background: #ebe4dc;
}
.garment {
  width: 136rpx;
  height: 188rpx;
  background: linear-gradient(110deg, #faf8f0, #cfcbbf);
}
.top {
  clip-path: polygon(30% 0, 70% 0, 100% 20%, 84% 39%, 75% 31%, 78% 100%, 22% 100%, 25% 31%, 16% 39%, 0 20%);
}
.trouser {
  background: linear-gradient(90deg, #626b65, #929a92);
  clip-path: polygon(17% 0, 83% 0, 78% 42%, 68% 100%, 51% 100%, 49% 47%, 32% 100%, 13% 100%, 22% 42%);
}
.skirt {
  background: linear-gradient(100deg, #665a50, #978678);
  clip-path: polygon(28% 0, 72% 0, 90% 100%, 10% 100%);
}
.olive .garment {
  background: linear-gradient(100deg, #788775, #a6b09f);
}
</style>
