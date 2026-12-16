<script setup lang="ts">
import type { Garment } from '@/api/wardrobe'
import { deleteWardrobeGarment, getWardrobeGarment } from '@/api/wardrobe'
import { useTokenStore } from '@/store/token'
import GarmentImage from './components/GarmentImage.vue'
import { garmentGenderLabels, topRoleLabels } from './garment-form'
import { wardrobeError } from './wardrobe-state'

definePage({ style: { navigationBarTitleText: '衣物详情', navigationBarBackgroundColor: '#f1f1f1' } })

const tokenStore = useTokenStore()
const garment = ref<Garment | null>(null)
const loading = ref(false)
const error = ref('')
const deleting = ref(false)
const confirming = ref(false)
let id = 0
let revision = 0
const session = computed(() => tokenStore.hasLogin ? tokenStore.validToken : '')
watch(session, () => {
  revision++
  garment.value = null
  loading.value = false
  deleting.value = false
  confirming.value = false
  error.value = '请先登录后查看衣物'
}, { flush: 'sync' })
onLoad((query) => {
  const rawId = query?.id
  id = typeof rawId === 'string' && /^[1-9]\d*$/.test(rawId) ? Number(rawId) : 0
})
async function load() {
  const current = ++revision
  const token = session.value
  garment.value = null
  error.value = ''
  if (!Number.isSafeInteger(id) || id <= 0) {
    error.value = '衣物编号无效'
    return
  }
  if (!token) {
    error.value = '请先登录后查看衣物'
    return
  }
  loading.value = true
  try {
    const result = await getWardrobeGarment(id)
    if (current === revision && token === session.value)
      garment.value = result
  }
  catch (reason) {
    if (current === revision && token === session.value)
      error.value = wardrobeError(reason)
  }
  finally {
    if (current === revision)
      loading.value = false
  }
}
onShow(() => {
  void load()
})
onUnmounted(() => {
  revision++
})
function edit() {
  if (!deleting.value && !confirming.value && garment.value)
    uni.navigateTo({ url: `/pages/wardrobe/add?id=${id}` })
}
function confirmDelete() {
  if (deleting.value || confirming.value || !garment.value || !session.value)
    return
  const token = session.value
  const current = revision
  confirming.value = true
  uni.showModal({
    title: '删除衣物',
    content: '确定删除这件衣物吗？删除后无法恢复。',
    success: async (result) => {
      if (!result.confirm || current !== revision || token !== session.value)
        return
      deleting.value = true
      error.value = ''
      try {
        await deleteWardrobeGarment(id)
        if (current === revision && token === session.value) {
          garment.value = null
          uni.showToast({ title: '删除成功', icon: 'success' })
          uni.navigateBack()
        }
      }
      catch (reason) {
        if (current === revision && token === session.value)
          uni.showToast({ title: wardrobeError(reason), icon: 'none' })
      }
      finally {
        if (current === revision)
          deleting.value = false
      }
    },
    complete: () => { confirming.value = false },
  })
}
</script>

<template>
  <view class="min-h-screen px-4 pb-10 pt-5">
    <view v-if="loading" class="py-8 text-center text-[#899189]">
      加载中…
    </view>
    <view v-else-if="error" class="py-8 text-center">
      <text class="mb-4 block text-[#899189]">{{ error }}</text>
      <wd-button size="small" plain @click="load">
        重试
      </wd-button>
    </view>
    <view v-else-if="garment">
      <view class="h-[600rpx]">
        <GarmentImage :path="garment.image_ref" />
      </view>
      <view class="mt-5 overflow-hidden rounded-[18rpx] bg-white px-4">
        <wd-cell title="分类" :value="garment.category_label" border />
        <wd-cell title="二级分类" :value="garment.subcategory_label || '未填写'" border />
        <wd-cell title="主色" :value="garment.color_label || '未填写'" border />
        <wd-cell title="辅色" :value="garment.secondary_color_label || '未填写'" border />
        <wd-cell title="图案" :value="garment.pattern_label || '未填写'" border />
        <wd-cell title="适用性别" :value="garment.gender ? garmentGenderLabels[garment.gender] : '未设置'" border />
        <wd-cell title="上身角色" :value="garment.top_role ? topRoleLabels[garment.top_role] : '未设置'" border />
        <wd-cell title="季节" :value="garment.season_labels.join('、') || '未填写'" border />
        <wd-cell title="场合" :value="garment.occasion_labels.join('、') || '未填写'" border />
        <wd-cell title="来源" :value="garment.source === 'manual' ? '手动录入' : '识别录入'" border />
        <wd-cell title="备注" :value="garment.notes || '未填写'" />
      </view>
      <view class="mt-5 flex gap-3">
        <wd-button plain :disabled="deleting || confirming" @click="edit">
          编辑
        </wd-button>
        <wd-button plain :disabled="deleting || confirming" :loading="deleting" @click="confirmDelete">
          {{ deleting ? '删除中…' : '删除' }}
        </wd-button>
      </view>
    </view>
  </view>
</template>
