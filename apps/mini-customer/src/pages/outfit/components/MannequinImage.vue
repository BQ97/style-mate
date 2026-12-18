<script setup lang="ts">
import { isPublicImagePath, publicImageUrl } from '@/api/customer-image'

const props = defineProps<{ path: string }>()
const failed = ref(false)
const attempt = ref(0)
watch(() => props.path, () => {
  failed.value = false
})
const image = computed(() => {
  const base = import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || ''
  if (!base.trim())
    return { url: '', message: '图片服务未配置，请联系管理员' }
  if (!isPublicImagePath(props.path))
    return { url: '', message: '图片地址无效' }
  try {
    return { url: publicImageUrl(base, props.path), message: '' }
  }
  catch {
    return { url: '', message: '图片服务配置无效，请联系管理员' }
  }
})
function retry() {
  attempt.value++
  failed.value = false
}
function preview() {
  if (!image.value.url || failed.value)
    return
  uni.previewImage({ urls: [image.value.url], current: image.value.url })
}
</script>

<template>
  <view class="h-full w-full center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]" @click="preview">
    <image
      v-if="image.url && !failed" :key="attempt" class="h-full w-full" :src="image.url" mode="aspectFit"
      @error="failed = true"
    />
    <view v-else class="flex flex-col items-center gap-2">
      <text>{{ image.message || '假人图加载失败，请检查网络' }}</text>
      <wd-button v-if="image.url && failed" size="small" plain @click="retry">
        重新加载图片
      </wd-button>
    </view>
  </view>
</template>
