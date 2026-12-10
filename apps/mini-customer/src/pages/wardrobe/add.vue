<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '添加衣物', navigationBarBackgroundColor: '#f1f1f1' } })

const categories = ['上装', '下装', '外套', '半身裙', '连衣裙', '鞋履']
const form = reactive({ name: '', category: '上装', color: '', season: '四季', image: '' })

function chooseImage() {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: (result) => { form.image = result.tempFilePaths[0] ?? '' },
  })
}

function showPrototypeNotice() {
  uni.showToast({ title: '页面骨架，暂未保存衣物', icon: 'none' })
}
</script>

<template>
  <view class="add-page min-h-screen bg-[#f1f1f1] px-4 pb-28 pt-5 text-[#252b25]">
    <text class="block text-[23rpx] text-[#8a938a] tracking-wide">NEW PIECE</text>
    <text class="mt-2 block text-[40rpx] font-semibold">记录一件喜欢的衣物</text>
    <text class="mt-2 block text-[26rpx] text-[#818a81]">补充基础信息，未来搭配更方便。</text>
    <view class="photo-card mt-6 h-[300rpx] center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]" @click="chooseImage">
      <image v-if="form.image" class="h-full w-full" :src="form.image" mode="aspectFill" />
      <view v-else class="flex flex-col items-center gap-2 text-[#798579]">
        <text class="text-[54rpx]">＋</text><text class="text-[29rpx]">添加衣物照片</text><text class="text-[23rpx] text-[#9aa39a]">拍照或从相册选择</text>
      </view>
    </view>
    <view class="form-card mt-6 overflow-hidden rounded-[18rpx] bg-white px-4">
      <wd-cell title="衣物名称" border>
        <template #value>
          <input v-model="form.name" class="text-right" placeholder="例如：米白色亚麻衬衫" :maxlength="100">
        </template>
      </wd-cell>
      <wd-cell title="主要颜色" border>
        <template #value>
          <input v-model="form.color" class="text-right" placeholder="例如：米白" :maxlength="50">
        </template>
      </wd-cell>
      <wd-cell title="衣物类别" :value="form.category" border />
      <view class="flex flex-wrap gap-2 pb-4">
        <text v-for="category in categories" :key="category" class="chip" :class="{ active: form.category === category }" @click="form.category = category">{{ category }}</text>
      </view>
      <wd-cell title="适用季节" :value="form.season" border />
      <view class="flex gap-2 pb-4">
        <text v-for="season in ['春夏', '秋冬', '四季']" :key="season" class="chip" :class="{ active: form.season === season }" @click="form.season = season">{{ season }}</text>
      </view>
    </view>
    <text class="mt-4 block text-center text-[23rpx] text-[#9aa39a]">图片仅用于当前页面预览，离开后不会保存</text>
    <wd-button class="mt-6 w-full" type="primary" size="large" round @click="showPrototypeNotice">
      保存衣物（演示）
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.add-page {
  --wot-cell-bg: #fff;
  --wot-cell-padding: 24rpx 0;
  --wot-cell-title-font-size: 27rpx;
  --wot-cell-title-color: #252b25;
  --wot-cell-border-color: #f0f1ec;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
}
.chip {
  padding: 12rpx 20rpx;
  border-radius: 28rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 23rpx;
}
.chip.active {
  background: #e2ebe1;
  color: #46624d;
}
</style>
