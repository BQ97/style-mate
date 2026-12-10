<script setup lang="ts">
import { sampleGarments } from '@/mock/customer'

definePage({ style: { navigationBarTitleText: 'AI 搭配', navigationBarBackgroundColor: '#f1f1f1' } })

const scenes = ['通勤', '周末', '约会', '日常']
const selectedScene = ref('通勤')
const selectedIds = ref<number[]>([1, 2])
const isTryOn = ref(false)
const selectedPieces = computed(() => sampleGarments.filter(piece => selectedIds.value.includes(piece.id)))

onLoad((query) => {
  isTryOn.value = query?.mode === 'try-on'
  if (isTryOn.value)
    uni.setNavigationBarTitle({ title: '虚拟试穿' })
})

function togglePiece(id: number) {
  selectedIds.value = selectedIds.value.includes(id)
    ? selectedIds.value.filter(selectedId => selectedId !== id)
    : [...selectedIds.value, id]
}

function showPrototypeNotice() {
  uni.showToast({ title: '页面骨架，暂未生成结果', icon: 'none' })
}
</script>

<template>
  <view class="editor-page min-h-screen bg-[#f1f1f1] px-4 pb-28 pt-5 text-[#252b25]">
    <text class="block text-[23rpx] text-[#8a938a] tracking-wide">{{ isTryOn ? 'VIRTUAL TRY-ON' : 'AI STYLING' }}</text>
    <text class="mt-2 block text-[40rpx] font-semibold">{{ isTryOn ? '先搭配，再看上身效果' : '为自己搭一套造型' }}</text>
    <text class="mt-2 block text-[26rpx] text-[#818a81] leading-relaxed">{{ isTryOn ? '选择衣橱单品，预览试穿流程。' : '选择场景和单品，开始整理搭配灵感。' }}</text>

    <view class="panel mt-6">
      <view class="flex items-end justify-between">
        <text class="text-[29rpx] font-semibold">使用场景</text><text class="text-[23rpx] text-[#929b92]">先确定穿着气质</text>
      </view>
      <view class="mt-4 flex flex-wrap gap-2">
        <text v-for="scene in scenes" :key="scene" class="chip" :class="{ active: selectedScene === scene }" @click="selectedScene = scene">{{ scene }}</text>
      </view>
    </view>
    <view class="panel mt-4">
      <view class="flex items-end justify-between">
        <text class="text-[29rpx] font-semibold">从我的衣橱选择</text><text class="text-[23rpx] text-[#929b92]">已选 {{ selectedPieces.length }} 件</text>
      </view>
      <view class="mt-3">
        <view v-for="piece in sampleGarments" :key="piece.id" class="flex items-center gap-3 border-b border-[#f0f1ec] py-2" @click="togglePiece(piece.id)">
          <view class="h-[62rpx] w-[62rpx] center rounded-[12rpx] bg-[#e8e5dc] text-[26rpx] text-[#657565]">
            ✦
          </view><text class="flex-1 text-[26rpx]">{{ piece.name }}</text><text class="text-[27rpx] text-[#52705a]">{{ selectedIds.includes(piece.id) ? '✓' : '＋' }}</text>
        </view>
      </view>
      <text class="mt-4 block text-[23rpx] text-[#9aa39a]">衣物为本地示例，选择仅在本页有效</text>
    </view>
    <view class="mt-4 flex overflow-hidden rounded-[18rpx] bg-[#dfe6dc]">
      <view class="h-[220rpx] w-[40%] center bg-[#c6d1c3] text-[66rpx] text-[#526b57]">
        ✦
      </view><view class="flex flex-1 flex-col justify-center gap-2 p-4">
        <text class="text-[23rpx] text-[#657565]">预览位置 · {{ selectedScene }}</text><text class="text-[29rpx] font-semibold">{{ isTryOn ? '试穿效果' : '搭配建议' }}</text><text class="text-[24rpx] text-[#68756a] leading-relaxed">生成后将在这里展示方案与说明。</text>
      </view>
    </view>
    <wd-button class="generate-button mt-6 w-full" type="primary" size="large" round @click="showPrototypeNotice">
      {{ isTryOn ? '生成试穿预览（演示）' : '生成搭配方案（演示）' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.panel {
  padding: 26rpx 24rpx;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.chip {
  padding: 16rpx 24rpx;
  border-radius: 30rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 25rpx;
}
.chip.active {
  background: #e2ebe1;
  color: #46624d;
  font-weight: 600;
}
.generate-button {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
}
</style>
