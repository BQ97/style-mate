<script setup lang="ts">
import type { SelectedPiece } from './draft'
import { getProducts } from '@/api/styling'
import { getWardrobePage } from '@/api/wardrobe'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { isPieceCompatible, outfitDraft, selectionComposition, toggleSelection } from './draft'
import { outfitError } from './errors'

definePage({ style: { navigationBarTitleText: '选择衣物' } })

const token = useTokenStore()
const session = () => token.hasLogin ? token.validToken : ''
const draft = outfitDraft(session(), session)
const taxonomy = useTaxonomy(session)
const taxonomyState = taxonomy.state
const composition = computed(() => selectionComposition(draft.selected, draft.planGender))
const kind = ref<'personal' | 'product'>(draft.source === 'store_products' ? 'product' : 'personal')
const filters = reactive<{ category_id: number | null, color_id: number | null, season_id: number | null, occasion_id: number | null, minPrice: string, maxPrice: string }>({ category_id: null, color_id: null, season_id: null, occasion_id: null, minPrice: '', maxPrice: '' })
const items = ref<SelectedPiece[]>([])
function itemImages() {
  return items.value.map(item => item.image_ref)
}
const page = ref(0)
const lastPage = ref(1)
const loading = ref(false)
const error = ref('')
let revision = 0

function reset() {
  revision++
  items.value = []
  page.value = 0
  lastPage.value = 1
  loading.value = false
  error.value = ''
}
watch(session, (value) => {
  reset()
  taxonomy.reset()
  Object.assign(filters, { category_id: null, color_id: null, season_id: null, occasion_id: null, minPrice: '', maxPrice: '' })
  outfitDraft(value)
}, { flush: 'sync' })

async function loadMore() {
  if (!token.ensureValidSession() || loading.value || page.value >= lastPage.value)
    return
  const startSession = session()
  const request = revision
  const next = page.value + 1
  const selectedKind = kind.value
  loading.value = true
  error.value = ''
  try {
    const common = {
      ...(filters.category_id !== null ? { category_id: filters.category_id } : {}),
      ...(filters.color_id !== null ? { color_id: filters.color_id } : {}),
    }
    let result: { data: SelectedPiece[], lastPage: number }
    if (selectedKind === 'personal') {
      const personal = await getWardrobePage(next, 20, {
        ...common,
        ...(filters.season_id !== null ? { season_id: filters.season_id } : {}),
        ...(filters.occasion_id !== null ? { occasion_id: filters.occasion_id } : {}),
      })
      result = { data: personal.data.map(item => ({ id: item.id, kind: 'personal', category_id: item.category_id, category_label: item.category_label, color_id: item.color_id, color_label: item.color_label, image_ref: item.image_ref, gender: item.gender, category: item.category, subcategory: item.subcategory, top_role: item.top_role })), lastPage: personal.last_page }
    }
    else {
      const min = filters.minPrice.trim()
      const max = filters.maxPrice.trim()
      if ((min && (!Number.isFinite(Number(min)) || Number(min) < 0)) || (max && (!Number.isFinite(Number(max)) || Number(max) < 0)) || (min && max && Number(max) < Number(min)))
        throw new Error('请输入有效的价格范围')
      const products = await getProducts(next, { ...common, ...(min ? { min_price: Number(min) } : {}), ...(max ? { max_price: Number(max) } : {}) })
      result = { data: products.data.map(item => ({ id: item.id, kind: 'product', category_id: item.category_id, category_label: item.category_label, color_id: item.color_id, color_label: item.color_label, image_ref: item.image_ref, gender: item.gender, category: item.category, subcategory: item.subcategory, top_role: item.top_role })), lastPage: products.lastPage }
    }
    if (request !== revision || session() !== startSession)
      return
    const seen = new Set(items.value.map(item => item.id))
    items.value.push(...result.data.filter((item) => {
      if (seen.has(item.id))
        return false
      seen.add(item.id)
      return true
    }))
    page.value = next
    lastPage.value = result.lastPage
  }
  catch (e) {
    if (request === revision && session() === startSession)
      error.value = outfitError(e, '加载失败，请重试')
  }
  finally {
    if (request === revision)
      loading.value = false
  }
}
function refresh() {
  reset()
  void loadMore()
}
function switchKind(value: 'personal' | 'product') {
  kind.value = value
  Object.assign(filters, { category_id: null, color_id: null, season_id: null, occasion_id: null, minPrice: '', maxPrice: '' })
  refresh()
}
function toggle(item: SelectedPiece) {
  try {
    toggleSelection(item)
  }
  catch (e) {
    uni.showToast({ title: e instanceof Error ? e.message : '无法选择', icon: 'none' })
  }
}
function genderLabel(gender: SelectedPiece['gender']) {
  return gender === 'male' ? '男装' : gender === 'female' ? '女装' : gender === 'unisex' ? '男女皆可' : '未设置适用性别'
}
function finish() {
  uni.navigateBack()
}
onLoad(() => {
  void taxonomy.load(true)
  refresh()
})
onReachBottom(loadMore)
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20">
    <view class="rounded-[18rpx] bg-white p-4">
      <view class="flex gap-2">
        <wd-button v-if="draft.source !== 'store_products'" size="small" :variant="kind === 'personal' ? 'base' : 'plain'" @click="switchKind('personal')">
          个人衣橱
        </wd-button>
        <wd-button v-if="draft.source !== 'personal_wardrobe'" size="small" :variant="kind === 'product' ? 'base' : 'plain'" @click="switchKind('product')">
          获准门店商品
        </wd-button>
      </view>
      <text class="mt-3 block text-[23rpx] text-[#68756a]">按分类与标签精确筛选；不支持关键词搜索。门店商品只读。</text>
      <view class="mt-2">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">分类</text>
        <TaxonomySingleSelect v-model="filters.category_id" :options="taxonomyState.data?.categories ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部分类" />
      </view>
      <view class="mt-2">
        <text class="mb-1 block text-[23rpx] text-[#68756a]">颜色</text>
        <TaxonomySingleSelect v-model="filters.color_id" :options="taxonomyState.data?.colors ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部颜色" />
      </view>
      <template v-if="kind === 'personal'">
        <view class="mt-2">
          <text class="mb-1 block text-[22rpx] text-[#68756a]">季节</text>
          <TaxonomySingleSelect v-model="filters.season_id" :options="taxonomyState.data?.seasons ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部季节" />
        </view>
        <view class="mt-2">
          <text class="mb-1 block text-[22rpx] text-[#68756a]">场合</text>
          <TaxonomySingleSelect v-model="filters.occasion_id" :options="taxonomyState.data?.occasions ?? []" :disabled="taxonomyState.loading" show-empty empty-label="全部场合" />
        </view>
      </template>
      <template v-else>
        <wd-input v-model="filters.minPrice" label="最低价格" placeholder="选填" clearable />
        <wd-input v-model="filters.maxPrice" label="最高价格" placeholder="选填" clearable />
      </template>
      <text v-if="taxonomyState.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
      <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
        <text class="text-[22rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
        <wd-button size="small" plain @click="taxonomy.load(true)">
          重试
        </wd-button>
      </view>
      <wd-button size="small" @click="refresh">
        应用筛选
      </wd-button>
    </view>
    <view class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[25rpx]">已选 {{ draft.selected.length }} 件（最多 4 件）</text>
      <text class="mt-1 block text-[22rpx]" :class="composition.complete ? 'text-[#435b49]' : 'text-[#68756a]'"><text v-if="composition.complete">组合完整 · </text>{{ composition.message }}</text>
      <view v-for="item in items" :key="item.id" class="flex items-center gap-3 border-b border-[#f0f1ec] py-3" @click="toggle(item)">
        <view class="h-[80rpx] w-[80rpx]">
          <GarmentImage :path="item.image_ref" :preview-paths="itemImages()" />
        </view>
        <view class="flex-1">
          <text class="block">{{ item.category_label }} · {{ item.color_label || '未填写颜色' }} · {{ genderLabel(item.gender) }}</text>
          <text v-if="item.top_role" class="block text-[21rpx] text-[#68756a]">上身角色：{{ { base: '仅单穿', inner: '可单穿/内搭', outer: '外套', both: '可内搭/外套' }[item.top_role] }}</text>
          <text v-if="!isPieceCompatible(item, draft.planGender)" class="block text-[22rpx] text-[#b54747]">不适用当前方案</text>
          <text v-if="!item.image_ref" class="text-[22rpx] text-[#8a938a]">无图，后续展示图需补图</text>
        </view>
        <text>{{ draft.selected.some(piece => piece.id === item.id) ? '✓' : '＋' }}</text>
      </view>
      <text v-if="loading" class="block py-3">加载中…</text>
      <text v-else-if="error" class="block py-3 text-[#b54747]">{{ error }}</text>
      <text v-else-if="!items.length" class="block py-3">没有符合条件的可选衣物</text>
      <wd-button v-if="error || page < lastPage" size="small" :disabled="loading" @click="loadMore">
        {{ error ? '重试' : '加载更多' }}
      </wd-button>
    </view>
    <wd-button class="mt-4 w-full" type="primary" @click="finish">
      完成选择
    </wd-button>
  </view>
</template>
