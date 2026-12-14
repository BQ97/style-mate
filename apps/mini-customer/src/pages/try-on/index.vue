<script setup lang="ts">
import type { OutfitDetail } from '@/api/outfit'
import type { TryOnInput, TryOnTask } from '@/api/try-on'
import { IMAGE_PRIVACY_NOTICE, isPublicImagePath, publicImageUrl } from '@/api/customer-image'
import { getDailyUsage, getOutfit, listOutfits } from '@/api/outfit'
import { getProducts } from '@/api/styling'
import { createTryOnTask, deleteTryOnTask, getTryOnTask, listTryOnTasks, routeId } from '@/api/try-on'
import { getWardrobePage } from '@/api/wardrobe'
import { useCustomerImage } from '@/hooks/useCustomerImage'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import { useTokenStore } from '@/store/token'

definePage({ style: { navigationBarTitleText: '本人虚拟试穿' } })

interface Piece { id: number, category: string, color: string | null, image_ref: string | null }
const token = useTokenStore()
const session = () => token.hasLogin ? token.validToken : ''
const photo = useCustomerImage()
const mode = ref<'outfit' | 'personal' | 'product'>('outfit')
const selectedOutfit = ref<OutfitDetail | null>(null)
const selectedPieces = ref<Piece[]>([])
const choices = ref<Piece[]>([])
const outfits = ref<OutfitDetail['outfit'][]>([])
const choicePage = ref(0)
const choiceLast = ref(1)
const choiceLoading = ref(false)
const history = ref<TryOnTask[]>([])
const historyPage = ref(0)
const historyLast = ref(1)
const historyLoading = ref(false)
const current = ref<TryOnTask | null>(null)
const resultImageFailed = ref(false)
const usage = ref<Awaited<ReturnType<typeof getDailyUsage>> | null>(null)
const busy = ref(false)
const error = ref('')
const choiceError = ref('')
const historyError = ref('')
let revision = 0
let choiceRevision = 0
let detailRevision = 0
let selectionRevision = 0
let historyRevision = 0
let usageRevision = 0

function message(e: unknown, fallback: string) {
  return e && typeof e === 'object' && 'message' in e && typeof e.message === 'string' ? e.message : fallback
}
function active(start: string, rev: number) {
  return !!start && session() === start && rev === revision
}
function clearChoices() {
  choiceRevision++
  choices.value = []
  outfits.value = []
  choicePage.value = 0
  choiceLast.value = 1
  choiceLoading.value = false
  choiceError.value = ''
}
function reset() {
  revision++
  detailRevision++
  selectionRevision++
  historyRevision++
  usageRevision++
  clearChoices()
  photo.reset()
  selectedOutfit.value = null
  selectedPieces.value = []
  history.value = []
  historyPage.value = 0
  historyLast.value = 1
  historyLoading.value = false
  current.value = null
  resultImageFailed.value = false
  usage.value = null
  busy.value = false
  error.value = ''
  historyError.value = ''
  mode.value = 'outfit'
}
watch(session, reset, { flush: 'sync' })
onUnload(reset)

async function loadUsage() {
  if (!token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = ++usageRevision
  try {
    const result = await getDailyUsage()
    if (active(start, rev) && request === usageRevision)
      usage.value = result
  }
  catch (e) {
    if (active(start, rev) && request === usageRevision) {
      usage.value = null
      error.value = message(e, '额度加载失败')
    }
  }
}
async function loadChoices() {
  if (choiceLoading.value || choicePage.value >= choiceLast.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = choiceRevision
  const next = choicePage.value + 1
  const kind = mode.value
  choiceLoading.value = true
  choiceError.value = ''
  try {
    if (kind === 'outfit') {
      const result = await listOutfits(next, 'saved')
      if (!active(start, rev) || request !== choiceRevision)
        return
      outfits.value.push(...result.data)
      choiceLast.value = result.lastPage
    }
    else {
      const result = kind === 'personal'
        ? await getWardrobePage(next, 20, {})
        : await getProducts(next)
      if (!active(start, rev) || request !== choiceRevision)
        return
      choices.value.push(...result.data.map(item => ({ id: item.id, category: item.category, color: item.color, image_ref: item.image_ref })))
      choiceLast.value = 'lastPage' in result ? result.lastPage : result.last_page
    }
    choicePage.value = next
  }
  catch (e) {
    if (active(start, rev) && request === choiceRevision)
      choiceError.value = message(e, '加载选择项失败')
  }
  finally {
    if (active(start, rev) && request === choiceRevision)
      choiceLoading.value = false
  }
}
function switchMode(value: typeof mode.value) {
  const changingType = (mode.value === 'outfit') !== (value === 'outfit')
  mode.value = value
  if (changingType) {
    selectedOutfit.value = null
    selectedPieces.value = []
  }
  selectionRevision++
  clearChoices()
  void loadChoices()
}
async function selectOutfit(id: number) {
  if (!token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = ++selectionRevision
  selectedOutfit.value = null
  choiceError.value = ''
  try {
    const result = await getOutfit(id)
    if (!active(start, rev) || request !== selectionRevision || mode.value !== 'outfit')
      return
    if (result.outfit.status !== 'saved' || result.items.length < 1 || result.items.length > 4
      || result.items.some(item => !isPublicImagePath(item.item_snapshot.image_ref))) {
      throw new Error('请选择包含 1–4 件有图片衣物的已保存方案')
    }
    selectedOutfit.value = result
  }
  catch (e) {
    if (active(start, rev) && request === selectionRevision)
      choiceError.value = message(e, '方案不可用')
  }
}
function togglePiece(item: Piece) {
  const index = selectedPieces.value.findIndex(piece => piece.id === item.id)
  if (index >= 0) {
    selectedPieces.value.splice(index, 1)
    return
  }
  if (!isPublicImagePath(item.image_ref)) {
    choiceError.value = '衣物缺少可用图片，请先补图'
    return
  }
  if (selectedPieces.value.length >= 4) {
    choiceError.value = '一次最多选择 4 件衣物'
    return
  }
  choiceError.value = ''
  selectedPieces.value.push(item)
}
async function loadHistory() {
  if (historyLoading.value || historyPage.value >= historyLast.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = historyRevision
  historyLoading.value = true
  historyError.value = ''
  try {
    const result = await listTryOnTasks(historyPage.value + 1)
    if (!active(start, rev) || request !== historyRevision)
      return
    history.value.push(...result.data)
    historyPage.value++
    historyLast.value = result.lastPage
  }
  catch (e) {
    if (active(start, rev) && request === historyRevision)
      historyError.value = message(e, '加载历史失败')
  }
  finally {
    if (active(start, rev) && request === historyRevision)
      historyLoading.value = false
  }
}
function refreshHistory() {
  historyRevision++
  history.value = []
  historyPage.value = 0
  historyLast.value = 1
  historyLoading.value = false
  void loadHistory()
}
async function openTask(id: number) {
  if (!token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  const request = ++detailRevision
  current.value = null
  resultImageFailed.value = false
  error.value = ''
  try {
    const result = await getTryOnTask(id)
    if (active(start, rev) && request === detailRevision)
      current.value = result
  }
  catch (e) {
    if (active(start, rev) && request === detailRevision)
      error.value = message(e, '任务加载失败')
  }
}
async function submit() {
  if (busy.value || !token.ensureValidSession())
    return
  const start = session()
  const rev = revision
  error.value = ''
  if (photo.state.status !== 'succeeded') {
    error.value = '请先选择并上传本人照片'
    return
  }
  const input: TryOnInput = mode.value === 'outfit'
    ? { person_image_ref: photo.state.imagePath, outfit_id: selectedOutfit.value?.outfit.id || 0 }
    : { person_image_ref: photo.state.imagePath, garment_ids: selectedPieces.value.map(piece => piece.id) }
  busy.value = true
  try {
    const id = await createTryOnTask(input)
    if (!active(start, rev))
      return
    await openTask(id)
    if (active(start, rev)) {
      refreshHistory()
      void loadUsage()
    }
  }
  catch (e) {
    if (active(start, rev)) {
      error.value = message(e, '提交失败，请重试')
      void loadUsage()
    }
  }
  finally {
    if (active(start, rev))
      busy.value = false
  }
}
function confirmDelete(task: TryOnTask) {
  const start = session()
  const rev = revision
  uni.showModal({
    title: '删除试穿任务',
    content: '确定删除该任务和结果？删除任务不保证删除上传原图，已分享的公开图片直链也可能仍可访问。',
    success: async (result) => {
      if (!result.confirm || !active(start, rev) || busy.value)
        return
      busy.value = true
      try {
        await deleteTryOnTask(task.task_id)
        if (!active(start, rev))
          return
        detailRevision++
        if (current.value?.task_id === task.task_id)
          current.value = null
        refreshHistory()
        void loadUsage()
      }
      catch (e) {
        if (active(start, rev))
          error.value = message(e, '删除失败')
      }
      finally {
        if (active(start, rev))
          busy.value = false
      }
    },
  })
}
const resultUrl = computed(() => {
  try {
    return current.value?.result ? publicImageUrl(import.meta.env.VITE_CUSTOMER_PUBLIC_IMAGE_BASE || '', current.value.result.image_ref) : ''
  }
  catch {
    return ''
  }
})
function previewResult() {
  if (resultUrl.value && !resultImageFailed.value)
    uni.previewImage({ urls: [resultUrl.value], current: resultUrl.value })
}
function statusText(status: TryOnTask['status']) {
  return { pending: '排队中', processing: '生成中', succeeded: '已完成', failed: '失败' }[status]
}
onLoad((query) => {
  void loadChoices()
  if (query?.outfit_id !== undefined) {
    const id = routeId(query.outfit_id)
    if (id)
      void selectOutfit(id)
    else
      choiceError.value = '方案编号无效'
  }
})
onShow(() => {
  void loadUsage()
  if (!historyPage.value)
    void loadHistory()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <text class="block text-[36rpx] font-semibold">本人虚拟试穿</text>
    <text class="mt-2 block text-[24rpx]">仅为视觉预览，不承诺尺码、合身度、面料质感或与实物一致；真实供应商效果尚待验收。</text>
    <text class="mt-2 block text-[24rpx] text-[#a14636]">{{ IMAGE_PRIVACY_NOTICE }} 删除任务不保证删除上传原图。</text>
    <text class="mt-2 block text-[24rpx]">任务及图片引用仅创建者可通过接口查看，但公开图片直链不受登录保护。</text>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">每日免费额度</text>
      <text v-if="usage" class="block">搭配方案与试穿合计：剩余 {{ usage.remaining }} / {{ usage.limit }} 次（以服务端为准）</text>
      <text v-else class="block">额度暂不可用，请刷新查看</text>
      <button size="mini" @click="loadUsage">
        刷新额度
      </button>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">选择方案或衣物（互斥）</text>
      <view class="mt-2 flex flex-wrap gap-2">
        <button size="mini" @click="switchMode('outfit')">
          {{ mode === 'outfit' ? '✓ ' : '' }}已存方案
        </button>
        <button size="mini" @click="switchMode('personal')">
          {{ mode === 'personal' ? '✓ ' : '' }}个人衣橱
        </button>
        <button size="mini" @click="switchMode('product')">
          {{ mode === 'product' ? '✓ ' : '' }}获准门店商品
        </button>
      </view>
      <text v-if="mode === 'outfit' && selectedOutfit" class="mt-2 block">已选：{{ selectedOutfit.outfit.title || `方案 ${selectedOutfit.outfit.id}` }}</text>
      <text v-if="mode !== 'outfit'" class="mt-2 block">已选 {{ selectedPieces.length }} / 4 件：{{ selectedPieces.map(item => item.category).join('、') }}</text>
      <view v-for="outfit in outfits" v-show="mode === 'outfit'" :key="outfit.id" class="border-b border-[#eee] py-3" @click="selectOutfit(outfit.id)">
        {{ selectedOutfit?.outfit.id === outfit.id ? '✓ ' : '' }}{{ outfit.title || `方案 ${outfit.id}` }}
      </view>
      <view v-for="item in choices" v-show="mode !== 'outfit'" :key="item.id" class="flex items-center gap-3 border-b border-[#eee] py-3" @click="togglePiece(item)">
        <view class="h-[80rpx] w-[80rpx]">
          <GarmentImage :path="item.image_ref" />
        </view>
        <text class="flex-1">{{ item.category }} · {{ item.color || '未填写颜色' }}{{ item.image_ref ? '' : '（缺图）' }}</text>
        <text>{{ selectedPieces.some(piece => piece.id === item.id) ? '✓' : '＋' }}</text>
      </view>
      <text v-if="choiceError" class="block text-[#b54747]">{{ choiceError }}</text>
      <text v-if="!choiceLoading && !outfits.length && !choices.length && !choiceError" class="block py-2">暂无可选项</text>
      <button v-if="choiceError || choicePage < choiceLast" size="mini" :disabled="choiceLoading" @click="loadChoices">
        {{ choiceLoading ? '加载中' : '加载更多 / 重试' }}
      </button>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">主动提供本人照片</text>
      <text class="block text-[24rpx]">请选择本人照片，上传后用于本次试穿；不会自动读取人像。</text>
      <image v-if="photo.state.localPath" class="mt-2 h-[300rpx] w-full" :src="photo.state.localPath" mode="aspectFit" />
      <text v-if="photo.state.error" class="block text-[#b54747]">{{ photo.state.error }}</text>
      <text v-if="photo.state.status === 'uploading'" class="block">上传中 {{ photo.state.progress }}%</text>
      <text v-if="photo.state.status === 'succeeded'" class="block">本人照片已上传</text>
      <view class="mt-2 flex flex-wrap gap-2">
        <button size="mini" @click="photo.choose">
          选择本人照片
        </button>
        <button size="mini" :disabled="!['ready', 'failed', 'cancelled'].includes(photo.state.status)" @click="photo.upload">
          上传照片
        </button>
        <button v-if="['choosing', 'validating', 'uploading'].includes(photo.state.status)" size="mini" @click="photo.cancel">
          取消
        </button>
        <button size="mini" @click="photo.reset">
          清除照片
        </button>
      </view>
    </view>
    <button class="mt-4" type="primary" :disabled="busy" @click="submit">
      {{ busy ? '处理中' : '创建试穿任务' }}
    </button>
    <text v-if="error" class="mt-3 block text-[#b54747]">{{ error }}</text>
    <view v-if="current" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">任务 #{{ current.task_id }} · {{ statusText(current.status) }}</text>
      <text v-if="current.status === 'failed'" class="block text-[#b54747]">{{ current.error_message || current.error_code || '生成失败' }}。可重新选择对象和本人照片后再次提交。</text>
      <template v-if="current.status === 'succeeded'">
        <text v-if="!resultUrl" class="block">公开图片地址未配置或配置无效，请联系管理员。</text>
        <text v-else-if="resultImageFailed" class="block">结果图片加载失败，请检查网络并刷新状态重试。</text>
        <image v-else class="mt-2 h-[600rpx] w-full" :src="resultUrl" mode="aspectFit" @click="previewResult" @error="resultImageFailed = true" />
      </template>
      <view class="mt-2 flex gap-2">
        <button size="mini" @click="openTask(current.task_id)">
          刷新状态
        </button>
        <button size="mini" :disabled="busy" @click="confirmDelete(current)">
          删除
        </button>
      </view>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block font-semibold">我的试穿历史</text>
      <view v-for="task in history" :key="task.task_id" class="flex items-center gap-2 border-b border-[#eee] py-2">
        <text class="flex-1" @click="openTask(task.task_id)">任务 #{{ task.task_id }} · {{ statusText(task.status) }} ›</text>
        <button size="mini" :disabled="busy" @click="confirmDelete(task)">
          删除
        </button>
      </view>
      <text v-if="!history.length && !historyLoading && !historyError" class="block">暂无历史</text>
      <text v-if="historyError" class="block text-[#b54747]">{{ historyError }}</text>
      <button v-if="historyError || historyPage < historyLast" size="mini" :disabled="historyLoading" @click="loadHistory">
        加载更多 / 重试
      </button>
    </view>
  </view>
</template>
