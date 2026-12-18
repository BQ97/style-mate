<script setup lang="ts">
import { fetchPrivateImage } from '@/api/images'

const props = defineProps<{ path: string | null }>()
const source = ref('')
const loading = ref(false)
const failed = ref(false)
let loadSequence = 0

async function loadImage(path: string | null) {
  const sequence = ++loadSequence
  source.value = ''
  failed.value = false
  if (!path) {
    loading.value = false
    return
  }

  loading.value = true
  try {
    const url = await fetchPrivateImage(path)
    if (sequence === loadSequence)
      source.value = url
  }
  catch {
    if (sequence === loadSequence)
      failed.value = true
  }
  finally {
    if (sequence === loadSequence)
      loading.value = false
  }
}

function previewImage() {
  if (!source.value)
    return
  uni.previewImage({ urls: [source.value] })
}

watch(() => props.path, (path) => {
  void loadImage(path)
}, { immediate: true })
</script>

<template>
  <view class="garment-image">
    <image
      v-if="source && !failed"
      class="garment-image__content"
      :src="source"
      mode="aspectFill"
      @click="previewImage"
      @error="failed = true"
    />
    <text v-else class="garment-image__placeholder">
      {{ loading ? '加载中…' : failed || path ? '图片暂不可用' : '暂无原图' }}
    </text>
  </view>
</template>

<style scoped lang="scss">
.garment-image {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 100%;
  overflow: hidden;
  border-radius: 16rpx;
  background: #e9ebe4;
}
.garment-image__content {
  width: 100%;
  height: 100%;
}
.garment-image__placeholder {
  padding: 8rpx;
  color: #899189;
  font-size: 22rpx;
  line-height: 1.4;
  text-align: center;
}
</style>
