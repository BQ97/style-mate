<script setup lang="ts">
import { isPublicImagePath, publicImageUrl } from '@/api/customer-image'

const props = defineProps<{ path: string | null, localPath?: string | null, adaptive?: boolean, quarterScreen?: boolean, previewPaths?: Array<string | null | undefined>, previewDisabled?: boolean }>()
const failed = ref(false)
const imageRatio = ref<number | null>(null)
watch([() => props.path, () => props.localPath], () => {
  failed.value = false
  imageRatio.value = null
})
const image = computed(() => {
  if (props.localPath)
    return { url: props.localPath, message: '' }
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
const rootStyle = computed(() => {
  if (props.quarterScreen)
    return { height: '25vh' }
  if (props.adaptive && imageRatio.value)
    return { aspectRatio: `${imageRatio.value}` }
  return undefined
})

function handleLoad(event: { detail?: { width?: number, height?: number } }) {
  const width = event.detail?.width
  const height = event.detail?.height
  if (Number.isFinite(width) && Number.isFinite(height) && width! > 0 && height! > 0)
    imageRatio.value = width! / height!
}

function resolvePreviewUrl(path: string | null | undefined) {
  if (!path)
    return ''
  const base = import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || ''
  if (!base.trim() || !isPublicImagePath(path))
    return ''
  try {
    return publicImageUrl(base, path)
  }
  catch {
    return ''
  }
}

function preview() {
  if (props.previewDisabled || !image.value.url || failed.value)
    return
  const current = image.value.url
  const group = Array.from(new Set((props.previewPaths?.length ? props.previewPaths : [props.path])
    .map(resolvePreviewUrl)
    .filter((url): url is string => !!url)))
  const urls = group.includes(current) ? group : [current, ...group]
  uni.previewImage({ urls, current })
}
</script>

<template>
  <view
    class="w-full center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]"
    :class="quarterScreen ? '' : adaptive ? 'min-h-[300rpx]' : 'h-full'"
    :style="rootStyle"
    @click="preview"
  >
    <image
      v-if="image.url && !failed"
      class="h-full w-full"
      :src="image.url"
      mode="aspectFit"
      @load="handleLoad"
      @error="failed = true"
    />
    <text v-else class="text-[24rpx] text-[#899189]">{{ image.message || '图片加载失败' }}</text>
  </view>
</template>
