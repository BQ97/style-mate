<script setup lang="ts">
import { isPublicImagePath, publicImageUrl } from '@/api/customer-image'

const props = defineProps<{ path: string | null }>()
const failed = ref(false)
watch(() => props.path, () => {
  failed.value = false
})
const image = computed(() => {
  if (!props.path)
    return { url: '', message: '暂无图片' }
  const base = import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || ''
  if (!base.trim())
    return { url: '', message: '图片服务未配置' }
  if (!isPublicImagePath(props.path))
    return { url: '', message: '图片地址无效' }
  try {
    return { url: publicImageUrl(base, props.path), message: '' }
  }
  catch {
    return { url: '', message: '图片服务配置无效' }
  }
})
</script>

<template>
  <view class="h-full w-full center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]">
    <image v-if="image.url && !failed" class="h-full w-full" :src="image.url" mode="aspectFill" @error="failed = true" />
    <text v-else class="text-[24rpx] text-[#899189]">{{ image.message || '图片加载失败' }}</text>
  </view>
</template>
