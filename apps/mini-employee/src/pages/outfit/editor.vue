<script setup lang="ts">
import type { OutfitGenerationInput, OutfitSource, PlanGender } from '@/api/outfit'
import type { GarmentTaxonomy } from '@/api/taxonomy'
import { areGarmentsEligibleForOutfit, createOutfitGeneration, filterGarmentsForPlanGender, getOutfit, getStoreGarment, isValidOutfitComposition, updateOutfitDraft } from '@/api/outfit'
import { getGarmentTaxonomy } from '@/api/taxonomy'
import { requireBusinessAccess } from '@/router/access'
import {
  clearLegacyOutfitStorage,
  getOutfitIdentityKey,
  getOutfitSessionSnapshot,
  getOutfitStorageKey,
  isSameOutfitSession,
} from './session'

definePage({ style: { navigationBarTitleText: 'AI 搭配' } })

const taxonomy = ref<GarmentTaxonomy | null>(null)
const taxonomyState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const selectedOccasionId = ref<number | null>(null)
const selectedPlanGender = ref<PlanGender | ''>('')
const planGenders: Array<{ label: string, value: PlanGender }> = [
  { label: '男装方案', value: 'male' },
  { label: '女装方案', value: 'female' },
]
const selectedSeasonIds = ref<number[]>([])
const sources: Array<{ label: string, value: OutfitSource }> = [
  { label: '门店衣橱', value: 'store_wardrobe' },
  { label: '门店商品', value: 'store_products' },
  { label: '两者均可', value: 'mixed' },
]
const selectedSource = ref<OutfitSource>('mixed')
const budget = ref('')
const excludedColorIds = ref<number[]>([])
const selectedIds = ref<number[]>([])
const isGenerating = ref(false)
const draftId = ref<number | null>(null)
const draftDescription = ref('')
const draftReady = ref(false)
const draftLoadError = ref('')

async function loadTaxonomy() {
  if (taxonomyState.value === 'loading')
    return
  taxonomyState.value = 'loading'
  try {
    taxonomy.value = await getGarmentTaxonomy()
    taxonomyState.value = 'ready'
  }
  catch {
    taxonomyState.value = 'error'
  }
}

function toggleSeason(id: number) {
  const index = selectedSeasonIds.value.indexOf(id)
  if (index >= 0)
    selectedSeasonIds.value.splice(index, 1)
  else
    selectedSeasonIds.value.push(id)
}

function toggleExcludedColor(id: number) {
  const index = excludedColorIds.value.indexOf(id)
  if (index >= 0)
    excludedColorIds.value.splice(index, 1)
  else
    excludedColorIds.value.push(id)
}

function selectionStorageKey() {
  const session = getOutfitSessionSnapshot()
  return session ? getOutfitStorageKey('selected-garments', session) : ''
}

function loadSelectedIds() {
  const key = selectionStorageKey()
  selectedIds.value = []
  clearLegacyOutfitStorage()
  if (!key)
    return

  const value: unknown = uni.getStorageSync(key)
  selectedIds.value = Array.isArray(value)
    ? [...new Set(value.filter((id): id is number => Number.isSafeInteger(id) && id > 0))]
    : []
}

onShow(loadSelectedIds)
async function restoreDraft(outfitId: number) {
  const session = getOutfitSessionSnapshot()
  if (!session)
    return
  isGenerating.value = true
  try {
    const response = await getOutfit(outfitId)
    if (!isSameOutfitSession(session))
      return
    if (response.outfit.status !== 'draft')
      throw new Error('只有草稿方案可以调整。')
    draftId.value = response.outfit.id
    draftDescription.value = response.outfit.description || ''
    selectedPlanGender.value = response.outfit.plan_gender || ''
    const conditions = response.outfit.conditions || {}
    if (['store_wardrobe', 'store_products', 'mixed'].includes(String(conditions.source)))
      selectedSource.value = conditions.source as OutfitSource
    if (typeof conditions.occasion_id === 'number' && Number.isSafeInteger(conditions.occasion_id))
      selectedOccasionId.value = conditions.occasion_id
    if (Array.isArray(conditions.season_ids))
      selectedSeasonIds.value = conditions.season_ids.filter((id): id is number => Number.isSafeInteger(id) && id > 0)
    if (Array.isArray(conditions.excluded_color_ids))
      excludedColorIds.value = conditions.excluded_color_ids.filter((id): id is number => Number.isSafeInteger(id) && id > 0)
    if (typeof conditions.budget_max === 'number' && Number.isFinite(conditions.budget_max))
      budget.value = String(conditions.budget_max)
    selectedIds.value = response.items.slice().sort((a, b) => a.position - b.position).map(item => item.garment_id)
    const key = selectionStorageKey()
    if (key)
      uni.setStorageSync(key, selectedIds.value)
    draftReady.value = true
    draftLoadError.value = ''
  }
  catch (error) {
    if (isSameOutfitSession(session)) {
      draftLoadError.value = error instanceof Error ? error.message : '草稿加载失败'
      uni.showToast({ title: error instanceof Error ? error.message : '草稿加载失败', icon: 'none' })
    }
  }
  finally {
    isGenerating.value = false
  }
}

onLoad((query) => {
  if (requireBusinessAccess())
    void loadTaxonomy()
  const requestedDraftId = Number(query?.draftId)
  if (Number.isSafeInteger(requestedDraftId) && requestedDraftId > 0) {
    draftId.value = requestedDraftId
    void restoreDraft(requestedDraftId)
  }
})

let observedIdentity = getOutfitIdentityKey()
watch(getOutfitIdentityKey, (identity) => {
  if (identity === observedIdentity)
    return
  observedIdentity = identity
  clearLegacyOutfitStorage()
  selectedOccasionId.value = null
  selectedPlanGender.value = ''
  selectedSeasonIds.value = []
  selectedSource.value = 'mixed'
  budget.value = ''
  excludedColorIds.value = []
  isGenerating.value = false
  loadSelectedIds()
}, { flush: 'sync' })

function openSelection() {
  uni.navigateTo({ url: '/pages/outfit/select' })
}

async function choosePlanGender(gender: PlanGender) {
  if (isGenerating.value)
    return
  selectedPlanGender.value = gender
  const session = getOutfitSessionSnapshot()
  if (!session || !selectedIds.value.length)
    return
  const ids = [...selectedIds.value]
  try {
    const garments = await Promise.all(ids.map(async id => (await getStoreGarment(id)).garment))
    if (!isSameOutfitSession(session) || selectedPlanGender.value !== gender)
      return
    const compatible = filterGarmentsForPlanGender(garments, gender)
      .map(garment => garment.id)
    const removed = ids.length - compatible.length
    selectedIds.value = compatible
    const key = selectionStorageKey()
    if (key)
      uni.setStorageSync(key, selectedIds.value)
    if (removed)
      uni.showToast({ title: `已移除 ${removed} 件不适用当前方案的衣物`, icon: 'none' })
  }
  catch {
    if (isSameOutfitSession(session))
      uni.showToast({ title: '无法校验所选衣物，请稍后重试', icon: 'none' })
  }
}

function removeSelected(id: number) {
  selectedIds.value = selectedIds.value.filter(selectedId => selectedId !== id)
  const key = selectionStorageKey()
  if (key)
    uni.setStorageSync(key, selectedIds.value)
}

async function generateLook() {
  if (draftId.value !== null)
    return
  if (!requireBusinessAccess())
    return
  const session = getOutfitSessionSnapshot()
  if (!session)
    return

  if (isGenerating.value)
    return
  if (!selectedPlanGender.value) {
    uni.showToast({ title: '请先选择男装或女装方案', icon: 'none' })
    return
  }
  if (selectedOccasionId.value === null) {
    uni.showToast({ title: '请选择使用场景', icon: 'none' })
    return
  }

  const budgetMax = budget.value.trim() ? Number(budget.value) : undefined
  if (budgetMax !== undefined && (!Number.isFinite(budgetMax) || budgetMax < 0)) {
    uni.showToast({ title: '预算上限必须是有效的非负数字', icon: 'none' })
    return
  }

  const input: OutfitGenerationInput = {
    source: selectedSource.value,
    occasion_id: selectedOccasionId.value,
    plan_gender: selectedPlanGender.value,
    ...(budgetMax !== undefined ? { budget_max: budgetMax } : {}),
    ...(selectedSeasonIds.value.length ? { season_ids: [...selectedSeasonIds.value] } : {}),
    ...(excludedColorIds.value.length ? { excluded_color_ids: [...excludedColorIds.value] } : {}),
    ...(selectedIds.value.length ? { garment_ids: selectedIds.value } : {}),
  }

  isGenerating.value = true
  try {
    if (input.garment_ids?.length) {
      const storeId = session.storeId
      const selectedGarments = await Promise.all(input.garment_ids.map(async (garmentId) => {
        const response = await getStoreGarment(garmentId)
        return response.garment
      }))
      if (!isSameOutfitSession(session))
        return
      if (!areGarmentsEligibleForOutfit(selectedGarments, input.source, storeId, input.plan_gender)) {
        uni.showToast({ title: '所选衣物已失效或与来源不匹配，请重新选择', icon: 'none' })
        return
      }
    }

    if (!isSameOutfitSession(session))
      return
    uni.setStorageSync(getOutfitStorageKey('last-generation', session), input)
    const task = await createOutfitGeneration(input)
    if (!isSameOutfitSession(session))
      return
    if (!Number.isSafeInteger(task.task_id) || task.task_id < 1) {
      uni.showToast({ title: '服务端未返回有效任务编号', icon: 'none' })
      return
    }
    if (task.is_simulated !== false) {
      uni.showToast({ title: '服务端任务不是已验证的真实任务，已拒绝展示', icon: 'none' })
      return
    }

    uni.navigateTo({ url: `/pages/outfit/result?taskId=${task.task_id}` })
  }
  catch (error) {
    if (!isSameOutfitSession(session))
      return
    const message = error instanceof Error ? error.message : '方案任务创建失败，请稍后重试'
    uni.showToast({ title: message, icon: 'none' })
  }
  finally {
    isGenerating.value = false
  }
}

async function updateDraftSelection() {
  if (!requireBusinessAccess() || !draftId.value || !draftReady.value || isGenerating.value)
    return
  const session = getOutfitSessionSnapshot()
  const planGender = selectedPlanGender.value
  if (!session || !planGender || !selectedIds.value.length) {
    uni.showToast({ title: '请选择有效的方案类型和衣物', icon: 'none' })
    return
  }
  isGenerating.value = true
  try {
    const garments = await Promise.all(selectedIds.value.map(async id => (await getStoreGarment(id)).garment))
    if (!isSameOutfitSession(session))
      return
    if (!areGarmentsEligibleForOutfit(garments, selectedSource.value, session.storeId, planGender)
      || !isValidOutfitComposition(garments, planGender)) {
      uni.showToast({ title: '所选衣物已失效或组合不符合方案规则，请重新选择', icon: 'none' })
      return
    }
    const input: OutfitGenerationInput = {
      source: selectedSource.value,
      occasion_id: selectedOccasionId.value || 0,
      plan_gender: planGender,
      ...(budget.value.trim() ? { budget_max: Number(budget.value) } : {}),
      ...(selectedSeasonIds.value.length ? { season_ids: [...selectedSeasonIds.value] } : {}),
      ...(excludedColorIds.value.length ? { excluded_color_ids: [...excludedColorIds.value] } : {}),
    }
    if (!Number.isSafeInteger(input.occasion_id) || input.occasion_id < 1
      || (input.budget_max !== undefined && (!Number.isFinite(input.budget_max) || input.budget_max < 0))) {
      uni.showToast({ title: '请检查场景和预算条件', icon: 'none' })
      return
    }
    const response = await updateOutfitDraft(draftId.value, {
      description: draftDescription.value,
      plan_gender: planGender,
      conditions: { ...input },
      items: selectedIds.value.map((garment_id, position) => ({ garment_id, position })),
    })
    if (!isSameOutfitSession(session))
      return
    uni.showToast({ title: '草稿已更新，旧假人图已失效', icon: 'success' })
    uni.redirectTo({ url: `/pages/outfit/detail?id=${response.outfit.id}` })
  }
  catch (error) {
    if (isSameOutfitSession(session))
      uni.showToast({ title: error instanceof Error ? error.message : '草稿更新失败，可重试', icon: 'none' })
  }
  finally {
    isGenerating.value = false
  }
}
</script>

<template>
  <view class="outfit-page">
    <view class="intro">
      <text class="eyebrow">AI STYLING</text>
      <text class="title">{{ draftId ? '调整搭配草稿' : '为顾客搭一套合适的造型' }}</text>
      <text class="desc">选择场景和店内衣物，快速得到一套搭配建议。</text>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">方案类型</text><text class="panel-note">必选，决定取用衣物</text>
      </view>
      <view class="scene-list">
        <text v-for="gender in planGenders" :key="gender.value" class="scene" :class="{ active: selectedPlanGender === gender.value }" @click="choosePlanGender(gender.value)">{{ gender.label }}</text>
      </view>
    </view>

    <view v-if="draftLoadError" class="panel">
      <text class="panel-note">{{ draftLoadError }} 草稿无法读取，因此不会创建新方案。</text>
      <text class="scene" @click="draftId && restoreDraft(draftId)">重新加载草稿</text>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">使用场景</text><text class="panel-note">先确定穿着气质</text>
      </view>
      <view v-if="taxonomyState === 'error'" class="taxonomy-error" @click="loadTaxonomy">
        分类规则加载失败，点击重试
      </view>
      <view class="scene-list">
        <text v-for="occasion in taxonomy?.occasions || []" :key="occasion.id" class="scene" :class="{ active: selectedOccasionId === occasion.id }" @click="selectedOccasionId = occasion.id">{{ occasion.label }}</text>
      </view>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">衣物来源</text><text class="panel-note">仅使用当前门店有权素材</text>
      </view>
      <view class="scene-list">
        <text v-for="source in sources" :key="source.value" class="scene" :class="{ active: selectedSource === source.value }" @click="selectedSource = source.value">{{ source.label }}</text>
      </view>
    </view>

    <view class="panel">
      <view class="panel-head">
        <text class="panel-title">已选单品</text><text class="panel-note">{{ selectedIds.length }} 件</text>
      </view>
      <view v-if="selectedIds.length" class="piece-list">
        <view v-for="id in selectedIds" :key="id" class="piece-row">
          <text class="piece-name">门店衣物 #{{ id }}</text>
          <text class="piece-remove" @click="removeSelected(id)">×</text>
        </view>
      </view>
      <view v-else class="selection-empty">
        手动选品可跳过，生成任务会使用所选来源中当前可用的门店衣物。
      </view>
      <view class="add-piece" @click="openSelection">
        ＋ 从门店衣橱添加
      </view>
    </view>

    <view class="panel condition-panel">
      <view class="panel-head">
        <text class="panel-title">本次条件</text><text class="panel-note">选填</text>
      </view>
      <view class="scene-list">
        <text class="scene" :class="{ active: !selectedSeasonIds.length }" @click="selectedSeasonIds = []">不限</text>
        <text v-for="season in taxonomy?.seasons || []" :key="season.id" class="scene" :class="{ active: selectedSeasonIds.includes(season.id) }" @click="toggleSeason(season.id)">{{ season.label }}</text>
      </view>
      <wd-input v-model="budget" label="预算上限" type="digit" placeholder="可留空，单位元" />
      <view class="scene-list">
        <text class="scene" :class="{ active: !excludedColorIds.length }" @click="excludedColorIds = []">不限制颜色</text>
        <text v-for="color in taxonomy?.colors || []" :key="color.id" class="scene" :class="{ active: excludedColorIds.includes(color.id) }" @click="toggleExcludedColor(color.id)">{{ color.label }}</text>
      </view>
    </view>

    <view class="result-card">
      <view class="result-visual">
        <view class="result-sun" /><view class="result-coat" />
      </view>
      <view class="result-copy">
        <text class="result-label">搭配方案</text><text class="result-title">等待真实方案结果</text><text class="result-desc">生成后才展示真实衣物与搭配理由。假人图是保存后的独立任务。</text>
      </view>
    </view>

    <wd-button v-if="!draftId" class="generate-button" type="primary" size="large" round :loading="isGenerating" :disabled="isGenerating" @click="generateLook">
      {{ isGenerating ? '正在创建任务…' : '生成搭配方案 ↗' }}
    </wd-button>
    <wd-button v-if="draftId" class="update-draft-button" type="primary" size="large" round :loading="isGenerating" :disabled="isGenerating || !draftReady" @click="updateDraftSelection">
      {{ isGenerating ? '正在校验并更新…' : draftReady ? '确认更新草稿 ↗' : '正在读取草稿…' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.outfit-page {
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  padding: 34rpx 32rpx 170rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
}
.intro {
  display: flex;
  flex-direction: column;
}
.eyebrow {
  font-size: 23rpx;
  color: #8a938a;
  letter-spacing: 2rpx;
}
.title {
  margin-top: 14rpx;
  font-size: 40rpx;
  line-height: 1.3;
  font-weight: 650;
}
.desc {
  margin-top: 12rpx;
  font-size: 26rpx;
  line-height: 1.5;
  color: #818a81;
}
.panel {
  margin-top: 28rpx;
  padding: 26rpx 24rpx;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
}
.panel-title {
  font-size: 29rpx;
  font-weight: 650;
}
.panel-note {
  font-size: 23rpx;
  color: #929b92;
}
.taxonomy-error {
  margin-top: 16rpx;
  color: #a64b42;
  font-size: 23rpx;
}
.scene-list {
  display: flex;
  gap: 16rpx;
  margin-top: 22rpx;
  overflow-x: auto;
}
.scene {
  padding: 16rpx 24rpx;
  border-radius: 30rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 25rpx;
}
.scene.active {
  background: #e2ebe1;
  color: #46624d;
  font-weight: 600;
}
.piece-list {
  margin-top: 18rpx;
}
.piece-row {
  display: flex;
  align-items: center;
  min-height: 88rpx;
  border-bottom: 1rpx solid #f0f1ec;
}
.piece-thumb {
  width: 58rpx;
  height: 58rpx;
  border-radius: 14rpx;
  background: #e8e5dc;
  display: grid;
  place-items: center;
}
.piece-shape {
  width: 28rpx;
  height: 40rpx;
  background: #d4d0c4;
  clip-path: polygon(30% 0, 70% 0, 100% 20%, 82% 38%, 74% 31%, 78% 100%, 22% 100%, 26% 31%, 18% 38%, 0 20%);
}
.piece-name {
  flex: 1;
  margin-left: 18rpx;
  font-size: 27rpx;
}
.piece-remove {
  font-size: 34rpx;
  color: #a0a79f;
}
.add-piece {
  padding-top: 22rpx;
  color: #52705a;
  font-size: 26rpx;
}
.result-card {
  display: flex;
  overflow: hidden;
  margin-top: 28rpx;
  border-radius: 18rpx;
  background: #dfe6dc;
}
.result-visual {
  position: relative;
  width: 44%;
  min-height: 230rpx;
  background: linear-gradient(145deg, #d8dfd4, #b4c0b1);
  overflow: hidden;
}
.result-sun {
  position: absolute;
  width: 170rpx;
  height: 170rpx;
  top: -38rpx;
  right: -42rpx;
  border-radius: 50%;
  background: #e9e5d8;
}
.result-coat {
  position: absolute;
  top: 52rpx;
  left: 72rpx;
  width: 112rpx;
  height: 154rpx;
  background: #f1eee4;
  clip-path: polygon(34% 0, 66% 0, 100% 25%, 83% 40%, 74% 33%, 78% 100%, 22% 100%, 26% 33%, 17% 40%, 0 25%);
}
.result-copy {
  flex: 1;
  padding: 28rpx 24rpx;
  display: flex;
  flex-direction: column;
}
.result-label {
  font-size: 23rpx;
  color: #657565;
}
.result-title {
  margin-top: 18rpx;
  font-size: 30rpx;
  font-weight: 650;
  line-height: 1.35;
}
.result-desc {
  margin-top: 12rpx;
  font-size: 24rpx;
  line-height: 1.5;
  color: #68756a;
}
.generate-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  bottom: calc(66px + env(safe-area-inset-bottom));
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
.selection-empty {
  min-height: 104rpx;
  margin-top: 20rpx;
  display: flex;
  align-items: center;
  color: #8c948c;
  font-size: 24rpx;
}
.condition-panel {
  --wot-cell-bg: transparent;
}
</style>
