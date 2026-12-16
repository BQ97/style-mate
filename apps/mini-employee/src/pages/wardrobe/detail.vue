<script setup lang="ts">
import type { RecognitionSessionScope, WardrobeItem } from '@/api/wardrobe'
import { clearRecognitionImagesExcept, deleteWardrobeItem, getWardrobeItem, isSameRecognitionScope } from '@/api/wardrobe'
import { fetchPrivateImage } from '@/api/images'
import { requireBusinessAccess } from '@/router/access'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'
import { garmentGenderLabels, topRoleLabels } from './garment-labels'

definePage({ style: { navigationBarTitleText: '衣物详情' } })

const garmentId = ref<number | null>(null)
const item = ref<WardrobeItem | null>(null)
const imageSource = ref('')
const status = ref<'loading' | 'ready' | 'not-found' | 'forbidden' | 'error'>('loading')
const deleting = ref(false)
const firstShow = ref(true)
const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
let pageScope: RecognitionSessionScope | null = null

function businessStatus(error: unknown) {
  if (typeof error !== 'object' || error === null)
    return 0
  if ('statusCode' in error && typeof error.statusCode === 'number' && error.statusCode !== 200)
    return error.statusCode
  if ('code' in error && typeof error.code === 'number')
    return error.code
  return 0
}

function currentPageScope(): RecognitionSessionScope | null {
  const employeeId = userStore.userInfo.userId
  const branchId = branchStore.currentBranch?.id
  if (!tokenStore.updateNowTime().hasLogin || !Number.isSafeInteger(employeeId) || employeeId <= 0 || !branchId)
    return null
  return { employeeId, branchId }
}

function resetDetailsForSessionChange() {
  clearRecognitionImagesExcept(currentPageScope())
  item.value = null
  imageSource.value = ''
  garmentId.value = null
  status.value = 'forbidden'
}

function sourceName(source: WardrobeItem['source']) {
  return source === 'store_product' ? '门店商品候选' : source === 'recognition' ? '识别录入' : '手动录入'
}

function saleStatusName(saleStatus: WardrobeItem['sale_status']) {
  return saleStatus === 'available' ? '可售' : saleStatus === 'unavailable' ? '不可售' : '未知'
}

async function loadItem() {
  if (!requireBusinessAccess())
    return
  const scope = pageScope
  if (!scope || !isSameRecognitionScope(scope, currentPageScope())) {
    resetDetailsForSessionChange()
    pageScope = currentPageScope()
    return
  }
  if (!garmentId.value) {
    status.value = 'not-found'
    return
  }
  status.value = 'loading'
  try {
    const response = await getWardrobeItem(garmentId.value)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetDetailsForSessionChange()
      pageScope = currentPageScope()
      return
    }
    item.value = response.garment
    status.value = 'ready'
    if (response.garment.image_ref) {
      try {
        imageSource.value = await fetchPrivateImage(response.garment.image_ref)
      }
      catch {
        imageSource.value = ''
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetDetailsForSessionChange()
        pageScope = currentPageScope()
        return
      }
    }
    else {
      imageSource.value = ''
    }
  }
  catch (error) {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetDetailsForSessionChange()
      pageScope = currentPageScope()
      return
    }
    const code = businessStatus(error)
    status.value = code === 403 ? 'forbidden' : code === 404 ? 'not-found' : 'error'
  }
}

onLoad((options) => {
  pageScope = currentPageScope()
  const parsedId = Number(options?.id)
  garmentId.value = Number.isSafeInteger(parsedId) && parsedId > 0 ? parsedId : null
  void loadItem()
})

onShow(() => {
  const current = currentPageScope()
  if (!isSameRecognitionScope(pageScope, current)) {
    resetDetailsForSessionChange()
    pageScope = current
    firstShow.value = false
    return
  }
  if (firstShow.value) {
    firstShow.value = false
    return
  }
  if (garmentId.value)
    void loadItem()
})

onHide(() => {
  const current = currentPageScope()
  if (!isSameRecognitionScope(pageScope, current)) {
    resetDetailsForSessionChange()
    pageScope = current
  }
})

function openEdit() {
  if (!item.value || !requireBusinessAccess() || !isSameRecognitionScope(pageScope, currentPageScope()))
    return
  uni.navigateTo({ url: `/pages/wardrobe/add?id=${item.value.id}` })
}

function openOutfitSelection() {
  if (!item.value || !requireBusinessAccess() || !isSameRecognitionScope(pageScope, currentPageScope()))
    return
  uni.navigateTo({ url: `/pages/outfit/select?garmentId=${item.value.id}` })
}

function confirmDelete() {
  if (!item.value || deleting.value || !requireBusinessAccess() || !isSameRecognitionScope(pageScope, currentPageScope()))
    return
  const scope = pageScope
  uni.showModal({
    title: '删除衣物',
    content: '删除后，该衣物不会再用于新搭配。已保存方案中的衣物快照不受影响。',
    confirmText: '确认删除',
    confirmColor: '#a64b42',
    success: async ({ confirm }) => {
      if (!confirm || !item.value)
        return
      deleting.value = true
      try {
        const response = await deleteWardrobeItem(item.value.id)
        if (!isSameRecognitionScope(scope, currentPageScope())) {
          resetDetailsForSessionChange()
          pageScope = currentPageScope()
          return
        }
        if (!response.deleted)
          throw new Error('删除未完成')
        uni.showToast({ title: '衣物已删除', icon: 'success' })
        setTimeout(() => uni.navigateBack(), 300)
      }
      catch {
        if (!isSameRecognitionScope(scope, currentPageScope())) {
          resetDetailsForSessionChange()
          pageScope = currentPageScope()
          return
        }
        uni.showToast({ title: '删除失败，请重试', icon: 'none' })
      }
      finally {
        deleting.value = false
      }
    },
  })
}
</script>

<template>
  <view class="detail-page">
    <text class="eyebrow">WARDROBE PIECE</text>
    <text class="title">衣物详情</text>

    <view v-if="status === 'loading'" class="state-card">
      正在加载衣物详情…
    </view>
    <view v-else-if="status === 'forbidden'" class="state-card">
      当前账号无权查看此门店衣物，请确认门店成员身份。
    </view>
    <view v-else-if="status === 'not-found'" class="state-card">
      衣物不存在或已删除，或详情链接无效。
    </view>
    <view v-else-if="status === 'error'" class="state-card">
      暂时无法读取衣物，请检查网络后重试。
      <wd-button class="retry-button" size="small" @click="loadItem">
        重试
      </wd-button>
    </view>

    <template v-else-if="item">
      <view class="photo-card">
        <image v-if="imageSource" :src="imageSource" mode="aspectFill" class="photo-image" />
        <text v-else>{{ item.image_ref ? '私有图片暂时无法读取' : '这件衣物没有照片' }}</text>
      </view>
      <view class="info-card">
        <text class="section-title">{{ item.subcategory_label || item.category_label || item.subcategory || item.category || '未分类' }}</text>
        <view class="info-row">
          <text>类别</text><text>{{ item.category_label || item.category || '未分类' }}</text>
        </view>
        <view v-if="item.subcategory || item.subcategory_label" class="info-row">
          <text>子类别</text><text>{{ item.subcategory_label || item.subcategory }}</text>
        </view>
        <view v-if="item.color || item.color_label || item.secondary_color || item.secondary_color_label" class="info-row">
          <text>颜色</text><text>{{ [item.color_label || item.color, item.secondary_color_label || item.secondary_color].filter(Boolean).join(' / ') }}</text>
        </view>
        <view v-if="item.pattern || item.pattern_label" class="info-row">
          <text>图案</text><text>{{ item.pattern_label || item.pattern }}</text>
        </view>
        <view class="info-row">
          <text>适用性别</text><text>{{ item.gender ? garmentGenderLabels[item.gender] : '未设置' }}</text>
        </view>
        <view class="info-row">
          <text>上身角色</text><text>{{ item.top_role ? topRoleLabels[item.top_role] : '未设置' }}</text>
        </view>
        <view v-if="item.season_labels.length || item.seasons.length" class="info-row">
          <text>季节</text><text>{{ (item.season_labels.length ? item.season_labels : item.seasons).join('、') }}</text>
        </view>
        <view v-if="item.occasion_labels.length || item.occasions.length" class="info-row">
          <text>场合</text><text>{{ (item.occasion_labels.length ? item.occasion_labels : item.occasions).join('、') }}</text>
        </view>
        <view class="info-row">
          <text>来源</text><text>{{ sourceName(item.source) }}</text>
        </view>
        <template v-if="item.source === 'store_product'">
          <view class="info-row">
            <text>价格</text><text>{{ item.price == null ? '未设置' : `¥${item.price}` }}</text>
          </view>
          <view class="info-row">
            <text>可售状态</text><text>{{ saleStatusName(item.sale_status) }}</text>
          </view>
        </template>
        <view v-if="item.brand" class="info-row">
          <text>品牌</text><text>{{ item.brand }}</text>
        </view>
        <view v-if="item.size" class="info-row">
          <text>尺码</text><text>{{ item.size }}</text>
        </view>
        <view v-if="item.notes" class="notes">
          {{ item.notes }}
        </view>
      </view>
      <view class="actions">
        <wd-button type="primary" block @click="openEdit">
          编辑衣物
        </wd-button>
        <wd-button block @click="openOutfitSelection">
          加入搭配
        </wd-button>
        <wd-button variant="plain" block :disabled="deleting" @click="confirmDelete">
          删除衣物
        </wd-button>
      </view>
    </template>
  </view>
</template>

<style scoped lang="scss">
.detail-page {
  min-height: 100vh;
  padding: 34rpx 32rpx 120rpx;
  box-sizing: border-box;
  color: #252b25;
  background: #f1f1f1;
}
.eyebrow {
  display: block;
  color: #8a938a;
  font-size: 23rpx;
  letter-spacing: 2rpx;
}
.title {
  display: block;
  margin-top: 14rpx;
  font-size: 40rpx;
  font-weight: 650;
}
.photo-card {
  display: flex;
  height: 480rpx;
  margin-top: 30rpx;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 18rpx;
  color: #7d897e;
  background: #e9ebe4;
  font-size: 25rpx;
}
.photo-image {
  width: 100%;
  height: 100%;
}
.info-card {
  margin-top: 28rpx;
  padding: 30rpx;
  border-radius: 18rpx;
  background: #fff;
}
.section-title {
  display: block;
  margin-bottom: 12rpx;
  font-size: 29rpx;
  font-weight: 600;
}
.info-row {
  display: flex;
  justify-content: space-between;
  gap: 20rpx;
  padding: 17rpx 0;
  border-bottom: 1px solid #f0f1ec;
  color: #68756a;
  font-size: 25rpx;
}
.info-row text:last-child {
  color: #252b25;
  text-align: right;
}
.notes {
  padding-top: 20rpx;
  color: #68756a;
  font-size: 25rpx;
  line-height: 1.6;
  white-space: pre-wrap;
}
.actions {
  display: flex;
  flex-direction: column;
  gap: 18rpx;
  margin-top: 28rpx;
}
.state-card {
  margin-top: 30rpx;
  padding: 48rpx 30rpx;
  border-radius: 18rpx;
  background: #fff;
  color: #68756a;
  font-size: 25rpx;
  line-height: 1.6;
  text-align: center;
}
.retry-button {
  display: block;
  margin: 20rpx auto 0;
}
</style>
