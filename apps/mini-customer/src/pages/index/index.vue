<script setup lang="ts">
import type { Garment } from '@/api/wardrobe'
import { getWardrobePage } from '@/api/wardrobe'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'

definePage({
  type: 'home',
  style: { navigationBarTitleText: '穿衣伴侣', navigationBarBackgroundColor: '#f1f1f1' },
})

const actions = [
  { icon: '＋', title: '添加衣物', note: '拍照或手动记录新单品', tone: 'sand', path: '/pages/wardrobe/add' },
  { icon: '✦', title: '智能穿搭', note: '从自己的衣橱寻找灵感', tone: 'sage', path: '/pages/outfit/editor' },
  { icon: '◉', title: '虚拟试穿', note: '预览一套造型的上身效果', tone: 'rose', path: '/pages/outfit/saved-list' },
]

const token = useTokenStore()
const userStore = useUserStore()
const session = () => token.hasLogin ? token.validToken : ''
const avatarInitial = computed(() => {
  const value = userStore.userInfo?.nickname?.trim() || userStore.userInfo?.name?.trim() || '我'
  return value.charAt(0) || '我'
})
const pieces = ref<Garment[]>([])
function pieceImages() {
  return pieces.value.map(piece => piece.image_ref)
}
const pieceState = ref('idle')
let revision = 0

function reset() {
  revision++
  pieces.value = []
  pieceState.value = 'idle'
}
watch(session, reset, { flush: 'sync' })

async function refresh() {
  reset()
  const start = session()
  if (!start)
    return
  const current = revision
  const active = () => revision === current && session() === start
  pieceState.value = 'loading'
  void getWardrobePage(1, 2, {}).then((result) => {
    if (active()) {
      pieces.value = result.data
      pieceState.value = 'ready'
    }
  }).catch(() => {
    if (active())
      pieceState.value = 'error'
  })
}
onShow(() => {
  void refresh()
})
onHide(reset)
onUnload(reset)

function openPage(path: string) {
  uni.navigateTo({ url: path })
}

function openWardrobe() {
  uni.switchTab({ url: '/pages/wardrobe/index' })
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] px-4 pb-24 pt-5 text-[#252b25]">
    <view class="mb-5 flex items-center justify-between">
      <view class="flex flex-col gap-1">
        <text class="text-[40rpx] font-semibold">你好，今天想怎么穿？</text>
        <text class="text-[24rpx] text-[#879187]">从衣橱里，找到适合自己的搭配</text>
      </view>
      <view class="profile-avatar h-[68rpx] w-[68rpx] center rounded-full bg-[#e5e9df] text-[28rpx] text-[#455448]">
        {{ avatarInitial }}
      </view>
    </view>

    <view class="hero relative h-[292rpx] flex overflow-hidden rounded-[22rpx] bg-[#dfe6dc]">
      <view class="z-1 w-[57%] flex flex-col p-[30rpx]">
        <text class="text-[23rpx] text-[#657565]">你的每日灵感</text>
        <text class="mt-3 text-[36rpx] font-semibold">让好衣服有新故事</text>
        <text class="mt-2 text-[25rpx] text-[#68756a] leading-relaxed">用已有单品，试试新的组合。</text>
        <wd-button class="hero-button mt-auto" type="primary" size="small" round @click="openPage('/pages/outfit/editor')">
          开始搭配 ↗
        </wd-button>
      </view>
      <view class="hero-art absolute bottom-0 right-0 top-0 w-[45%]">
        <view class="sun" />
        <view class="coat" />
        <text class="absolute bottom-3 right-3 text-[21rpx] text-white">日常灵感 / 01</text>
      </view>
    </view>

    <view class="mb-4 mt-8 flex items-end justify-between">
      <text class="text-[31rpx] font-semibold">快捷入口</text>
      <text class="text-[24rpx] text-[#8b938b]">为自己搭一套</text>
    </view>
    <view class="action-list overflow-hidden rounded-[18rpx] bg-white">
      <wd-cell v-for="(action, index) in actions" :key="action.title" :title="action.title" :label="action.note" :border="index > 0" clickable center @click="openPage(action.path)">
        <template #prefix>
          <view class="action-icon" :class="action.tone">
            {{ action.icon }}
          </view>
        </template>
        <template #suffix>
          <text class="text-[28rpx] text-[#879187]">↗</text>
        </template>
      </wd-cell>
    </view>

    <view class="mb-4 mt-8 flex items-end justify-between">
      <text class="text-[31rpx] font-semibold">最近收进衣橱</text>
      <text class="text-[24rpx] text-[#536d59]" @click="openWardrobe">全部衣物 ↗</text>
    </view>
    <view v-if="pieces.length" class="grid grid-cols-2 gap-2">
      <view v-for="piece in pieces" :key="piece.id" @click="openPage(`/pages/wardrobe/detail?id=${piece.id}`)">
        <view class="h-[240rpx]">
          <GarmentImage :path="piece.image_ref" :preview-paths="pieceImages()" />
        </view>
        <text class="mt-2 block text-[27rpx]">{{ piece.subcategory_label ? `${piece.category_label} · ${piece.subcategory_label}` : piece.category_label }}</text>
        <text class="mt-1 block text-[23rpx] text-[#8c948c]">{{ piece.color_label || '未填写颜色' }} · {{ piece.season_labels.join(' / ') || '未填写季节' }}</text>
      </view>
    </view>
    <view v-else class="rounded-[18rpx] bg-white p-4 text-[24rpx] text-[#68756a]">
      {{ !session() ? '登录后查看自己的衣橱' : pieceState === 'loading' ? '加载中…' : pieceState === 'error' ? '衣物加载失败，请重试' : '衣橱还是空的，添加第一件衣物吧' }}
      <wd-button v-if="pieceState === 'error'" size="small" plain @click="refresh">
        重试
      </wd-button>
      <wd-button v-if="!session()" size="small" plain @click="openPage('/pages/login/index')">
        登录
      </wd-button>
      <wd-button v-else-if="pieceState === 'ready'" size="small" plain @click="openPage('/pages/wardrobe/add')">
        添加衣物
      </wd-button>
    </view>
  </view>
</template>

<style scoped lang="scss">
.hero-button {
  width: 214rpx;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-small: 33px;
  --wot-button-radius-main: 34rpx;
  --wot-button-font-size-small: 28rpx;
}
.hero-art {
  overflow: hidden;
  background: linear-gradient(145deg, #d8dfd4, #b4c0b1);
}
.sun {
  position: absolute;
  top: -34rpx;
  right: -42rpx;
  width: 210rpx;
  height: 210rpx;
  border-radius: 50%;
  background: #e9e5d8;
}
.coat {
  position: absolute;
  top: 68rpx;
  right: 46rpx;
  width: 150rpx;
  height: 214rpx;
  background: linear-gradient(110deg, #f4f1e8, #d8d3c6);
  clip-path: polygon(34% 0, 66% 0, 100% 25%, 83% 40%, 74% 33%, 78% 100%, 22% 100%, 26% 33%, 17% 40%, 0 25%);
}
.action-list {
  --wot-cell-bg: #fff;
  --wot-cell-bg-active: #f5f7f5;
  --wot-cell-padding: 20rpx 22rpx;
  --wot-cell-title-font-size: 29rpx;
  --wot-cell-title-color: #252b25;
  --wot-cell-label-font-size: 24rpx;
  --wot-cell-label-color: #9aa098;
  --wot-cell-border-color: #f0f1ec;
}
.action-list :deep(.wd-cell__right) {
  flex: none;
  width: 32rpx;
}
.action-list :deep(.wd-cell__label) {
  white-space: nowrap;
}
.action-icon {
  width: 70rpx;
  height: 70rpx;
  margin-right: 20rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 20rpx;
  font-size: 34rpx;
}
.sage {
  background: #e7eee5;
  color: #54705b;
}
.rose {
  background: #f2e9e3;
  color: #ad7b67;
}
.sand {
  background: #f1eee3;
  color: #9b8658;
}
</style>
