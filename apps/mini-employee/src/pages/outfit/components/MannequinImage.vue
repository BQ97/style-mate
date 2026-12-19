<script setup lang="ts">
import { fetchPrivateImage } from '@/api/images'

const props = defineProps<{ path: string }>()
const source = ref('')
const loading = ref(false)
const failed = ref(false)
let attempt = 0
let sequence = 0

async function load() {
  const current = ++sequence
  source.value = ''
  failed.value = false
  if (!props.path) {
    loading.value = false
    return
  }
  loading.value = true
  try {
    const url = await fetchPrivateImage(props.path)
    if (current === sequence)
      source.value = url
  }
  catch {
    if (current === sequence)
      failed.value = true
  }
  finally {
    if (current === sequence)
      loading.value = false
  }
}

function retry() {
  attempt++
  void load()
}

function preview() {
  if (!source.value || failed.value)
    return
  uni.previewImage({ urls: [source.value], current: source.value })
}

watch(() => props.path, () => {
  attempt++
  void load()
}, { immediate: true })
</script>

<template>
  <view class="h-full w-full center overflow-hidden rounded-[18rpx] bg-[#e9ebe4]" @click="preview">
    <image
      v-if="source && !failed"
      :key="attempt"
      class="h-full w-full"
      :src="source"
      mode="aspectFit"
      @error="failed = true"
    />
    <view v-else class="flex flex-col items-center gap-2">
      <text>{{ loading ? '正在加载假人展示图…' : '假人图加载失败，请检查网络' }}</text>
      <wd-button v-if="!loading && path" size="small" plain @click.stop="retry">
        重新加载图片
      </wd-button>
    </view>
  </view>
</template>
