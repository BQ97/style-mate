<script setup lang="ts">
import type { OutfitDetail, ServiceDetail } from '@/api/outfit'
import { createServiceClaimLink, getOutfit, getServiceDetail, revokeServiceClaimLink, saveOutfit } from '@/api/outfit'
import GarmentImage from '@/components/GarmentImage.vue'
import { requireBusinessAccess } from '@/router/access'
import { garmentGenderLabels, topRoleLabels } from '../wardrobe/garment-labels'
import {
  clearLegacyOutfitStorage,
  getOutfitIdentityKey,
  getOutfitSessionSnapshot,
  isSameOutfitSession,
} from './session'
import { resolveOutfitRoleLabels } from './outfit-roles'

definePage({ style: { navigationBarTitleText: '已保存方案详情' } })

const outfitId = ref<number | null>(null)
const detail = ref<OutfitDetail | null>(null)
const actualRoleLabels = computed(() => detail.value
  ? resolveOutfitRoleLabels(detail.value.items.map(item => ({
      category: item.item_snapshot.category,
      top_role: item.item_snapshot.top_role,
    })))
  : [])
const service = ref<ServiceDetail | null>(null)
const claimUrl = ref('')
const serviceError = ref('')
const loading = ref(false)
const saving = ref(false)
const sharing = ref(false)
const errorMessage = ref('')
let detailGeneration = 0
let shareGeneration = 0
let pageActive = false
let observedIdentity = getOutfitIdentityKey()

function parseId(value: unknown): number | null {
  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
}

onLoad((query) => {
  outfitId.value = parseId(query?.id)
})

async function loadDetail() {
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return
  if (outfitId.value === null) {
    errorMessage.value = '缺少有效的方案编号。'
    return
  }

  const generation = ++detailGeneration
  loading.value = true
  errorMessage.value = ''
  try {
    const response = await getOutfit(outfitId.value)
    if (!pageActive || generation !== detailGeneration || !isSameOutfitSession(session))
      return
    detail.value = response
    service.value = null
    serviceError.value = ''
    if (response.outfit.service_id) {
      try {
        const serviceResponse = await getServiceDetail(response.outfit.service_id)
        if (!pageActive || generation !== detailGeneration || !isSameOutfitSession(session))
          return
        service.value = serviceResponse
      }
      catch (error) {
        if (!pageActive || generation !== detailGeneration || !isSameOutfitSession(session))
          return
        serviceError.value = error instanceof Error ? error.message : '关联服务暂不可用'
      }
    }
  }
  catch (error) {
    if (!pageActive || generation !== detailGeneration || !isSameOutfitSession(session))
      return
    errorMessage.value = error instanceof Error ? error.message : '方案详情加载失败'
  }
  finally {
    if (generation === detailGeneration)
      loading.value = false
  }
}

onShow(() => {
  pageActive = true
  void loadDetail()
})
function clearShareUrl() {
  pageActive = false
  detailGeneration += 1
  shareGeneration += 1
  claimUrl.value = ''
  detail.value = null
  service.value = null
  serviceError.value = ''
  loading.value = false
  saving.value = false
  sharing.value = false
}
onHide(clearShareUrl)
onUnload(clearShareUrl)

watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  clearLegacyOutfitStorage()
  clearShareUrl()
  errorMessage.value = '员工或门店已切换，旧方案内容已清除。'
  saving.value = false
  sharing.value = false
}, { flush: 'sync' })

function openRender() {
  if (requireBusinessAccess() && detail.value?.outfit.status === 'saved')
    uni.navigateTo({ url: `/pages/outfit/render?id=${detail.value.outfit.id}` })
}

function editDraft() {
  if (requireBusinessAccess() && detail.value?.outfit.status === 'draft')
    uni.navigateTo({ url: `/pages/outfit/editor?draftId=${detail.value.outfit.id}` })
}

async function saveDraft() {
  if (!requireBusinessAccess() || !detail.value || saving.value)
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return

  saving.value = true
  try {
    const response = await saveOutfit(detail.value.outfit.id)
    if (!pageActive || !isSameOutfitSession(session))
      return
    uni.showToast({ title: response.status === 'saved' ? '方案已保存' : '未能保存方案', icon: 'none' })
    await loadDetail()
  }
  catch (error) {
    if (!pageActive || !isSameOutfitSession(session))
      return
    uni.showToast({ title: error instanceof Error ? error.message : '保存失败，可重试', icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

async function createShareLink() {
  if (!requireBusinessAccess() || !service.value || sharing.value)
    return
  const session = getOutfitSessionSnapshot()
  if (!session || !pageActive)
    return

  const generation = ++shareGeneration
  const serviceId = service.value.service.id
  sharing.value = true
  claimUrl.value = ''
  try {
    const expiresAt = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString()
    const response = await createServiceClaimLink(serviceId, expiresAt)
    if (!pageActive || generation !== shareGeneration || !isSameOutfitSession(session))
      return
    if (!response.url || !response.link_id)
      throw new Error('服务端未返回有效领取链接。')
    claimUrl.value = response.url
    copyShareLink()
    try {
      const serviceResponse = await getServiceDetail(serviceId)
      if (!pageActive || generation !== shareGeneration || !isSameOutfitSession(session))
        return
      service.value = serviceResponse
    }
    catch (error) {
      if (!pageActive || generation !== shareGeneration || !isSameOutfitSession(session))
        return
      serviceError.value = error instanceof Error ? error.message : '领取链接已创建，但服务记录刷新失败'
    }
  }
  catch (error) {
    if (!pageActive || generation !== shareGeneration || !isSameOutfitSession(session))
      return
    uni.showToast({ title: error instanceof Error ? error.message : '创建分享链接失败', icon: 'none' })
  }
  finally {
    sharing.value = false
  }
}

function copyShareLink() {
  if (!claimUrl.value)
    return
  uni.setClipboardData({
    data: claimUrl.value,
    success: () => uni.showToast({ title: '领取链接已复制', icon: 'success' }),
    fail: () => uni.showToast({ title: '链接已创建，请手动复制下方地址', icon: 'none' }),
  })
}

function revokeLink(linkId: number) {
  const session = getOutfitSessionSnapshot()
  if (!service.value || !session || !pageActive)
    return
  const generation = ++shareGeneration
  const serviceId = service.value.service.id
  uni.showModal({
    title: '撤销领取链接',
    content: '撤销后顾客将无法再使用该链接。',
    success: async (result) => {
      if (!result.confirm || !pageActive || !isSameOutfitSession(session) || generation !== shareGeneration)
        return
      try {
        await revokeServiceClaimLink(serviceId, linkId)
        if (!pageActive || !isSameOutfitSession(session) || generation !== shareGeneration)
          return
        if (claimUrl.value)
          claimUrl.value = ''
        await loadDetail()
      }
      catch (error) {
        if (!pageActive || !isSameOutfitSession(session) || generation !== shareGeneration)
          return
        uni.showToast({ title: error instanceof Error ? error.message : '撤销失败', icon: 'none' })
      }
    },
  })
}
</script>

<template>
  <view class="detail-page">
    <text class="eyebrow">SAVED OUTFIT</text>
    <text class="title">{{ detail?.outfit.title || (outfitId ? `方案 #${outfitId}` : '方案详情') }}</text>
    <view v-if="loading && !detail" class="card">
      <text class="card-title">正在加载方案…</text>
    </view>
    <view v-else-if="errorMessage" class="card error-card">
      <text class="card-title">方案暂不可用</text>
      <text class="card-note">{{ errorMessage }}</text>
      <wd-button class="card-action" size="small" variant="plain" @click="loadDetail">
        重新加载
      </wd-button>
    </view>
    <template v-else-if="detail">
      <view class="card">
        <text class="card-title">{{ detail.outfit.status === 'saved' ? '已保存方案' : '方案草稿' }}</text>
        <text v-if="detail.outfit.plan_gender" class="card-note">方案类型：{{ detail.outfit.plan_gender === 'male' ? '男装' : '女装' }}</text>
        <text class="card-note">{{ detail.outfit.description || '暂无整体说明' }}</text>
        <view v-for="(item, index) in detail.items" :key="`${item.garment_id}-${item.position}`" class="item-row">
          <view class="item-image">
            <GarmentImage :path="item.item_snapshot.image_ref" />
          </view>
          <view class="item-copy">
            <text class="item-title">{{ item.position + 1 }}. {{ item.item_snapshot.subcategory_label || item.item_snapshot.subcategory || item.item_snapshot.category_label || item.item_snapshot.category || `衣物 #${item.garment_id}` }}</text>
            <text v-if="actualRoleLabels[index]" class="item-note">本次穿着角色：{{ actualRoleLabels[index] }}</text>
            <text class="item-note">{{ [item.item_snapshot.color_label || item.item_snapshot.color, item.item_snapshot.pattern_label || item.item_snapshot.pattern].filter(Boolean).join(' · ') || '快照中没有额外属性' }}</text>
            <text v-if="item.item_snapshot.gender || item.item_snapshot.top_role" class="item-note">{{ [item.item_snapshot.gender ? garmentGenderLabels[item.item_snapshot.gender] : '', item.item_snapshot.top_role ? topRoleLabels[item.item_snapshot.top_role] : ''].filter(Boolean).join(' · ') }}</text>
          </view>
        </view>
      </view>
      <view class="card">
        <text class="card-title">假人展示图</text>
        <text class="card-note">{{ detail.outfit.mannequin_image_ref ? '方案已有展示图引用；请从私有图片预览能力加载，引用本身不会作为公开图片地址使用。' : '尚无展示图。生成任务独立于方案保存，失败不会影响文字方案。' }}</text>
        <wd-button v-if="detail.outfit.status === 'saved'" class="card-action" size="small" variant="plain" @click="openRender">
          查看生成状态
        </wd-button>
      </view>
      <view v-if="detail.outfit.status === 'draft'" class="card">
        <text class="card-title">保存草稿</text>
        <text class="card-note">保存后可进入假人图与既有分享流程；顾客资料为可选项，本页不会要求提供。</text>
        <wd-button class="card-action" size="small" variant="plain" @click="editDraft">
          调整单品与条件
        </wd-button>
        <wd-button class="card-action" size="small" type="primary" :loading="saving" :disabled="saving" @click="saveDraft">
          确认保存
        </wd-button>
      </view>
      <view v-if="detail.outfit.status === 'saved'" class="card">
        <text class="card-title">分享给顾客（可选）</text>
        <text class="card-note">{{ service ? `关联服务 #${service.service.id}。创建的领取链接有效 24 小时；链接创建不代表顾客已领取。` : serviceError || '该方案没有可用于分享的关联服务。' }}</text>
        <text v-if="claimUrl" class="claim-url" user-select>{{ claimUrl }}</text>
        <wd-button v-if="claimUrl" class="card-action" size="small" variant="plain" @click="copyShareLink">
          复制当前链接
        </wd-button>
        <wd-button v-if="service" class="card-action" size="small" type="primary" :loading="sharing" :disabled="sharing" @click="createShareLink">
          创建并复制领取链接
        </wd-button>
        <view v-for="link in service?.claim_links || []" :key="link.id" class="link-row">
          <view class="link-copy">
            <text class="link-state">{{ link.revoked_at ? '已撤销' : new Date(link.expires_at).getTime() <= Date.now() ? '已过期' : '有效' }}</text>
            <text class="item-note">失效时间：{{ link.expires_at }}</text>
          </view>
          <text v-if="!link.revoked_at && new Date(link.expires_at).getTime() > Date.now()" class="revoke-link" @click="revokeLink(link.id)">撤销</text>
        </view>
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
.card {
  margin-top: 28rpx;
  padding: 28rpx 26rpx;
  border-radius: 18rpx;
  background: #fff;
}
.card-title {
  display: block;
  font-size: 29rpx;
  font-weight: 600;
}
.card-note {
  display: block;
  margin-top: 14rpx;
  color: #818a81;
  font-size: 25rpx;
  line-height: 1.6;
}
.card-action {
  margin-top: 20rpx;
}
.error-card {
  border: 1rpx solid #f1d9d3;
}
.item-row,
.link-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-top: 18rpx;
  padding-top: 18rpx;
  border-top: 1rpx solid #f0f1ec;
}
.item-row {
  display: flex;
  align-items: flex-start;
  justify-content: flex-start;
  gap: 18rpx;
}
.item-image {
  flex-shrink: 0;
  width: 120rpx;
  height: 120rpx;
}
.item-copy {
  flex: 1;
  min-width: 0;
}
.item-title,
.link-state {
  display: block;
  font-size: 25rpx;
  font-weight: 600;
}
.item-note {
  display: block;
  margin-top: 8rpx;
  color: #818a81;
  font-size: 22rpx;
}
.claim-url {
  display: block;
  margin-top: 16rpx;
  padding: 16rpx;
  overflow-wrap: anywhere;
  border-radius: 12rpx;
  background: #f5f6f2;
  color: #48604d;
  font-size: 22rpx;
}
.revoke-link {
  margin-left: 18rpx;
  color: #9c6257;
  font-size: 23rpx;
}
</style>
