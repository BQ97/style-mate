<script setup lang="ts">
import type { RecognitionSessionScope, WardrobeItemInput, WardrobeSource } from '@/api/wardrobe'
import { clearRecognitionImagesExcept, createWardrobeItem, getRecognitionTask, getRememberedRecognitionImage, getWardrobeItem, hasRequiredGarmentImage, isSameRecognitionScope, updateWardrobeItem } from '@/api/wardrobe'
import { fetchPrivateImage, uploadPrivateImage } from '@/api/images'
import { getErrorMessage } from '@/http/tools/enum'
import { useBranchStore, useTokenStore, useUserStore } from '@/store'
import { requireBusinessAccess } from '@/router/access'
import { garmentGenderLabels, topRoleLabels } from './garment-labels'

definePage({ style: { navigationBarTitleText: '门店衣物' } })

const branchStore = useBranchStore()
const tokenStore = useTokenStore()
const userStore = useUserStore()
const categories = [
  { label: '上装', value: 'tops' },
  { label: '下装', value: 'bottoms' },
  { label: '连衣裙', value: 'dresses' },
  { label: '外套', value: 'outerwear' },
  { label: '鞋履', value: 'shoes' },
  { label: '配饰', value: 'accessories' },
]
const seasons = [
  { label: '春', value: 'spring' },
  { label: '夏', value: 'summer' },
  { label: '秋', value: 'autumn' },
  { label: '冬', value: 'winter' },
  { label: '四季', value: 'all_season' },
]
const categoryOptions = categories.map(category => ({ label: category.label, value: category.value }))
const seasonOptions = seasons.map(season => ({ label: season.label, value: season.value }))
const categoryPickerVisible = ref(false)
const seasonPickerVisible = ref(false)
const garmentId = ref<number | null>(null)
const recognitionTaskId = ref<number | null>(null)
const imageRef = ref<string | null>(null)
const pageState = ref<'ready' | 'loading' | 'error'>('ready')
const saving = ref(false)
const saveError = ref('')
const firstShow = ref(true)
let pageScope: RecognitionSessionScope | null = null
const form = reactive({
  category: '',
  subcategory: '',
  color: '',
  secondaryColor: '',
  pattern: '',
  gender: '' as '' | keyof typeof garmentGenderLabels,
  topRole: '' as '' | keyof typeof topRoleLabels,
  seasons: [] as string[],
  occasions: '',
  source: 'manual' as WardrobeSource,
  brand: '',
  size: '',
  price: '',
  saleStatus: 'unknown',
  notes: '',
  localImage: '',
})
const categoryPickerValue = computed({
  get: () => [form.category],
  set: (values: string[]) => {
    form.category = values[0] || ''
  },
})
const seasonPickerValue = computed({
  get: () => [form.seasons[0] || ''],
  set: (values: string[]) => {
    form.seasons = values[0] ? [values[0]] : []
  },
})
const canSubmitImage = computed(() => hasRequiredGarmentImage(imageRef.value, form.localImage))
watch(() => form.category, (category) => {
  if (category.trim() !== 'tops' && category.trim() !== 'outerwear' && form.topRole)
    form.topRole = ''
})

function currentPageScope(): RecognitionSessionScope | null {
  const employeeId = userStore.userInfo.userId
  const branchId = branchStore.currentBranch?.id
  if (!tokenStore.updateNowTime().hasLogin || !Number.isSafeInteger(employeeId) || employeeId <= 0 || !branchId)
    return null
  return { employeeId, branchId }
}

function resetFormForSessionChange() {
  clearRecognitionImagesExcept(currentPageScope())
  garmentId.value = null
  recognitionTaskId.value = null
  imageRef.value = null
  form.category = ''
  form.subcategory = ''
  form.color = ''
  form.secondaryColor = ''
  form.pattern = ''
  form.gender = ''
  form.topRole = ''
  form.seasons = []
  form.occasions = ''
  form.source = 'manual'
  form.brand = ''
  form.size = ''
  form.price = ''
  form.saleStatus = 'unknown'
  form.notes = ''
  form.localImage = ''
  saveError.value = '登录账号或门店已切换，已清除旧会话衣物与图片引用。'
  pageState.value = 'ready'
}

function guardPageScope() {
  const current = currentPageScope()
  if (!current || !isSameRecognitionScope(pageScope, current)) {
    resetFormForSessionChange()
    pageScope = current
    return false
  }
  return true
}

function openCategoryPicker() {
  if (saving.value)
    return
  categoryPickerVisible.value = true
}

function openSeasonPicker() {
  if (saving.value)
    return
  seasonPickerVisible.value = true
}

function chooseImage() {
  if (!requireBusinessAccess())
    return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: (result) => {
      form.localImage = result.tempFilePaths[0] || ''
      imageRef.value = null
    },
  })
}

function chooseSource(source: 'manual' | 'store_product') {
  if (!saving.value && !garmentId.value)
    form.source = source
}

function openManualEntry() {
  uni.redirectTo({ url: '/pages/wardrobe/add' })
}

function applyItem(item: {
  category: string
  subcategory: string | null
  color: string | null
  secondary_color: string | null
  pattern: string | null
  gender: 'male' | 'female' | 'unisex' | null
  top_role: 'base' | 'inner' | 'outer' | 'both' | null
  seasons: string[]
  occasions: string[]
  source: WardrobeSource
  brand: string | null
  size: string | null
  price: number | string | null
  sale_status: 'available' | 'unavailable' | 'unknown' | null
  notes: string | null
}) {
  form.category = item.category
  form.subcategory = item.subcategory || ''
  form.color = item.color || ''
  form.secondaryColor = item.secondary_color || ''
  form.pattern = item.pattern || ''
  form.gender = item.gender || ''
  form.topRole = item.top_role || ''
  form.seasons = [...item.seasons]
  form.occasions = item.occasions.join(', ')
  form.source = item.source
  form.brand = item.brand || ''
  form.size = item.size || ''
  form.price = item.price == null ? '' : String(item.price)
  form.saleStatus = item.sale_status || 'unknown'
  form.notes = item.notes || ''
}

async function loadEditItem(id: number) {
  const scope = pageScope
  if (!scope)
    return
  pageState.value = 'loading'
  try {
    const response = await getWardrobeItem(id)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    garmentId.value = response.garment.id
    imageRef.value = response.garment.image_ref
    applyItem(response.garment)
    if (imageRef.value) {
      try {
        form.localImage = await fetchPrivateImage(imageRef.value)
      }
      catch {
        form.localImage = ''
        saveError.value = '原图片暂时无法读取；保存其他属性仍可继续。'
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetFormForSessionChange()
        pageScope = currentPageScope()
        return
      }
    }
    pageState.value = 'ready'
  }
  catch (error) {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    pageState.value = 'error'
    const code = typeof error === 'object' && error !== null && 'code' in error && typeof error.code === 'number'
      ? error.code
      : typeof error === 'object' && error !== null && 'statusCode' in error && typeof error.statusCode === 'number'
        ? error.statusCode
        : 0
    saveError.value = code === 403
      ? '当前账号无权编辑此门店衣物。'
      : code === 404
        ? '衣物不存在或已删除，无法编辑。'
        : '衣物信息加载失败，请检查网络后重试。'
  }
}

async function loadRecognitionCandidate(taskId: number) {
  const scope = pageScope
  if (!scope)
    return
  pageState.value = 'loading'
  recognitionTaskId.value = taskId
  try {
    const task = await getRecognitionTask(taskId)
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    if (task.is_simulated) {
      pageState.value = 'error'
      saveError.value = '服务端返回了非真实识别任务，此结果不会用于入橱。'
      return
    }
    if (task.status !== 'succeeded' || !task.result) {
      pageState.value = 'error'
      saveError.value = task.status === 'failed' ? task.error_message || '识别未成功，请重试或手动录入。' : '识别仍在处理中，请返回识别页查看进度。'
      return
    }
    const attributes = task.result.attributes
    applyItem({
      category: attributes.category,
      subcategory: attributes.subcategory,
      color: attributes.color,
      secondary_color: attributes.secondary_color,
      pattern: attributes.pattern,
      gender: attributes.gender,
      top_role: attributes.top_role,
      seasons: attributes.seasons,
      occasions: attributes.occasions,
      source: 'recognition',
      brand: attributes.brand,
      size: attributes.size,
      price: attributes.price,
      sale_status: null,
      notes: null,
    })
    imageRef.value = getRememberedRecognitionImage(taskId, scope) || null
    if (imageRef.value) {
      try {
        form.localImage = await fetchPrivateImage(imageRef.value)
        saveError.value = ''
      }
      catch {
        saveError.value = '原图片暂时无法读取，确认保存仍会保留已授权的原图引用。'
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetFormForSessionChange()
        pageScope = currentPageScope()
        return
      }
    }
    else {
      saveError.value = '此任务的原图引用不可恢复；请从识别页确认，或重新手动录入。'
    }
    pageState.value = 'ready'
  }
  catch {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    pageState.value = 'error'
    saveError.value = '无法读取识别任务，请确认任务仍属于当前账号和门店。'
  }
}

onLoad((options) => {
  if (!requireBusinessAccess())
    return
  pageScope = currentPageScope()
  if (!pageScope) {
    pageState.value = 'error'
    saveError.value = '无法确认当前员工和门店身份，请重新登录。'
    return
  }
  const id = Number(options?.id)
  const taskId = Number(options?.taskId)
  if (Number.isSafeInteger(id) && id > 0) {
    void loadEditItem(id)
  }
  else if (Number.isSafeInteger(taskId) && taskId > 0) {
    void loadRecognitionCandidate(taskId)
  }
  else if (typeof options?.imageRef === 'string' && options.imageRef) {
    try {
      imageRef.value = decodeURIComponent(options.imageRef)
      void fetchPrivateImage(imageRef.value).then((source) => {
        if (isSameRecognitionScope(pageScope, currentPageScope()))
          form.localImage = source
      }).catch(() => {
        saveError.value = '原图片暂时无法读取，请重新拍摄或选择衣物照片。'
      })
    }
    catch {
      saveError.value = '原图片引用无效，请重新拍摄或选择衣物照片。'
    }
  }
})

onShow(() => {
  guardPageScope()
  if (firstShow.value) {
    firstShow.value = false
    return
  }
  guardPageScope()
})

onHide(() => {
  guardPageScope()
})

async function savePiece() {
  if (saving.value)
    return
  if (!requireBusinessAccess())
    return
  if (!guardPageScope()) {
    uni.showToast({ title: '账号或门店已切换，请重新载入衣物', icon: 'none' })
    return
  }
  const scope = pageScope
  if (!scope)
    return
  if (!branchStore.currentBranch) {
    uni.showToast({ title: '请先确认当前门店身份', icon: 'none' })
    return
  }
  if (!form.category) {
    uni.showToast({ title: '请选择衣物类别', icon: 'none' })
    return
  }
  if (form.topRole && form.category !== 'tops' && form.category !== 'outerwear') {
    saveError.value = '上身穿着角色仅适用于上衣和外套'
    return
  }
  if (form.source === 'store_product' && form.price.trim() && (!Number.isFinite(Number(form.price)) || Number(form.price) < 0)) {
    uni.showToast({ title: '请填写有效的非负价格', icon: 'none' })
    return
  }
  if (form.source === 'recognition' && (!recognitionTaskId.value || !imageRef.value)) {
    uni.showToast({ title: '无法恢复识别原图，请重新识别或手动录入', icon: 'none' })
    return
  }
  if (!canSubmitImage.value) {
    saveError.value = garmentId.value
      ? '这件衣物当前没有照片，请先补充衣物照片再保存。'
      : '新建衣物必须先拍摄或选择有效的衣物照片。'
    uni.showToast({ title: saveError.value, icon: 'none' })
    return
  }

  saving.value = true
  saveError.value = ''
  try {
    if (form.localImage && !imageRef.value) {
      const upload = await uploadPrivateImage(form.localImage)
      if (!upload.url) {
        throw new Error('图片上传成功但未返回有效图片引用')
      }
      if (!isSameRecognitionScope(scope, currentPageScope())) {
        resetFormForSessionChange()
        pageScope = currentPageScope()
        return
      }
      imageRef.value = upload.url
    }

    const payload: WardrobeItemInput = {
      category: form.category,
      subcategory: form.subcategory.trim() || null,
      color: form.color.trim() || null,
      secondary_color: form.secondaryColor.trim() || null,
      pattern: form.pattern.trim() || null,
      gender: form.gender || null,
      top_role: form.topRole || null,
      seasons: form.seasons,
      occasions: form.occasions.split(',').map(value => value.trim()).filter(Boolean),
      source: form.source,
      brand: form.brand.trim() || null,
      size: form.size.trim() || null,
      notes: form.notes.trim() || null,
      ...(imageRef.value ? { image_ref: imageRef.value } : {}),
      ...(form.source === 'store_product'
        ? {
            price: form.price.trim() ? Number(form.price) : null,
            sale_status: form.saleStatus as 'available' | 'unavailable' | 'unknown',
          }
        : {}),
      ...(form.source === 'recognition' && recognitionTaskId.value
        ? { recognition_task_id: recognitionTaskId.value }
        : {}),
    }

    if (garmentId.value) {
      const editableFields = {
        ...(imageRef.value ? { image_ref: imageRef.value } : {}),
        category: payload.category,
        subcategory: payload.subcategory,
        color: payload.color,
        secondary_color: payload.secondary_color,
        pattern: payload.pattern,
        gender: payload.gender,
        top_role: payload.top_role,
        seasons: payload.seasons,
        occasions: payload.occasions,
        brand: payload.brand,
        size: payload.size,
        notes: payload.notes,
        ...(form.source === 'store_product'
          ? { price: payload.price, sale_status: payload.sale_status }
          : {}),
      }
      await updateWardrobeItem(garmentId.value, editableFields)
    }
    else {
      await createWardrobeItem(payload)
    }
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    uni.showToast({ title: garmentId.value ? '衣物已更新' : '衣物已添加', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 300)
  }
  catch (error) {
    if (!isSameRecognitionScope(scope, currentPageScope())) {
      resetFormForSessionChange()
      pageScope = currentPageScope()
      return
    }
    saveError.value = getErrorMessage(error, '保存失败，已保留表单内容，请检查网络或重试。')
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <view class="add-page">
    <view class="intro">
      <text class="eyebrow">{{ garmentId ? 'EDIT PIECE' : 'NEW PIECE' }}</text>
      <text class="title">{{ garmentId ? '编辑门店衣物' : '添加一件门店衣物' }}</text>
      <text class="desc">{{ garmentId ? '补充照片后再保存；现存无图衣物补图前不能用于新生图。' : '新建衣物必须先上传有效照片，再填写或确认属性。' }}</text>
    </view>

    <view class="photo-card" :class="{ disabled: saving || pageState !== 'ready' }" @click="chooseImage">
      <image v-if="form.localImage" :src="form.localImage" class="preview-image" mode="aspectFill" />
      <view v-else class="photo-placeholder">
        <text class="photo-icon">＋</text><text class="photo-title">添加衣物照片</text><text class="photo-note">拍照或从相册选择</text>
      </view>
    </view>

    <view v-if="pageState === 'loading'" class="form-card status-card">
      正在读取衣物信息…
    </view>
    <view v-else-if="pageState === 'error'" class="form-card status-card">
      <text>{{ saveError || '衣物信息加载失败。' }}</text>
      <wd-button v-if="recognitionTaskId" class="manual-button" size="small" @click="openManualEntry">
        改为手动录入
      </wd-button>
      <wd-button v-else class="manual-button" size="small" @click="loadEditItem(garmentId || 0)">
        重试
      </wd-button>
    </view>

    <template v-else>
      <view class="form-card">
        <wd-cell title="类别" :value="categories.find(item => item.value === form.category)?.label || form.category || '请选择'" is-link clickable @click="openCategoryPicker" />
        <wd-input v-model="form.color" :disabled="saving" label="主色" placeholder="例如：米白、炭灰" />
        <view class="source-row">
          <text class="source-label">适用性别</text>
          <text :class="{ selected: form.gender === '' }" @click="form.gender = ''">未设置</text>
          <text v-for="(label, value) in garmentGenderLabels" :key="value" :class="{ selected: form.gender === value }" @click="form.gender = value">{{ label }}</text>
        </view>
        <view v-if="['tops', 'outerwear'].includes(form.category)" class="source-row">
          <text class="source-label">上身角色</text>
          <text :class="{ selected: form.topRole === '' }" @click="form.topRole = ''">未设置</text>
          <text v-for="(label, value) in topRoleLabels" :key="value" :class="{ selected: form.topRole === value }" @click="form.topRole = value">{{ label }}</text>
        </view>
        <wd-cell title="适用季节" :value="form.seasons.map(value => seasons.find(item => item.value === value)?.label || value).join('、') || '请选择'" is-link clickable @click="openSeasonPicker" />
      </view>

      <view class="extra-card">
        <text class="extra-title">更多属性（选填）</text>
        <wd-input v-model="form.subcategory" :disabled="saving" label="子类别" placeholder="选填" />
        <wd-input v-model="form.secondaryColor" :disabled="saving" label="辅色" placeholder="选填" />
        <wd-input v-model="form.pattern" :disabled="saving" label="图案" placeholder="选填" />
        <wd-input v-model="form.occasions" :disabled="saving" label="场合" placeholder="多个用逗号分隔" />
        <wd-input v-model="form.brand" :disabled="saving" label="品牌" placeholder="选填" />
        <wd-input v-model="form.size" :disabled="saving" label="尺码" placeholder="选填" />
        <wd-input v-model="form.notes" :disabled="saving" label="备注" placeholder="选填" />
        <template v-if="!garmentId">
          <view class="source-row">
            <text :class="{ selected: form.source === 'manual' }" @click="chooseSource('manual')">手动录入</text>
            <text :class="{ selected: form.source === 'store_product' }" @click="chooseSource('store_product')">门店商品候选</text>
          </view>
        </template>
        <template v-else>
          <wd-cell title="衣物来源" :value="form.source === 'store_product' ? '门店商品候选' : form.source === 'recognition' ? '识别录入' : '手动录入'" />
        </template>
        <template v-if="form.source === 'store_product'">
          <wd-input v-model="form.price" :disabled="saving" label="参考价格" type="digit" placeholder="选填，单位元" />
          <wd-cell title="可售状态" :value="form.saleStatus === 'available' ? '可售' : form.saleStatus === 'unavailable' ? '不可售' : '未知'" />
          <view class="source-row">
            <text v-for="status in ['available', 'unavailable', 'unknown']" :key="status" :class="{ selected: form.saleStatus === status }" @click="form.saleStatus = status">{{ status === 'available' ? '可售' : status === 'unavailable' ? '不可售' : '未知' }}</text>
          </view>
        </template>
        <text v-if="saveError" class="save-error">{{ saveError }}</text>
      </view>
    </template>

    <wd-picker v-model="categoryPickerValue" v-model:visible="categoryPickerVisible" :columns="categoryOptions" title="选择类别" />
    <wd-picker v-model="seasonPickerValue" v-model:visible="seasonPickerVisible" :columns="seasonOptions" title="选择季节" />
    <wd-button
      v-if="pageState === 'ready'"
      class="save-button"
      type="primary"
      size="large"
      round
      :loading="saving"
      :disabled="saving || !canSubmitImage || (form.source === 'recognition' && !imageRef)"
      @click="savePiece"
    >
      {{ saving ? '正在保存…' : '保存衣物 ↗' }}
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.add-page {
  --wot-cell-bg: #fff;
  --wot-cell-padding: 24rpx 0;
  --wot-cell-title-font-size: 27rpx;
  --wot-cell-title-color: #252b25;
  --wot-cell-border-color: #f0f1ec;
  --wot-cell-value-color: #536751;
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
.photo-card {
  height: 300rpx;
  margin-top: 30rpx;
  overflow: hidden;
  border-radius: 18rpx;
  background: #e9ebe4;
}
.preview-image {
  width: 100%;
  height: 100%;
}
.photo-placeholder {
  height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  color: #798579;
}
.photo-icon {
  font-size: 54rpx;
  line-height: 1;
}
.photo-title {
  margin-top: 16rpx;
  font-size: 29rpx;
}
.photo-note {
  margin-top: 8rpx;
  font-size: 23rpx;
  color: #9aa39a;
}
.form-card {
  margin-top: 28rpx;
  overflow: hidden;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.save-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  bottom: calc(66px + env(safe-area-inset-bottom));
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
.form-card {
  --wot-cell-padding: 24rpx;
  --wot-cell-border-margin-horizontal: 24rpx;
}
.extra-card {
  margin-top: 28rpx;
  padding: 20rpx 24rpx;
  border: 1px solid #e9ede9;
  border-radius: 18rpx;
  background: #fff;
}
.extra-title {
  display: block;
  padding: 10rpx 0;
  color: #596e5d;
  font-size: 26rpx;
  font-weight: 600;
}
.source-row {
  display: flex;
  flex-wrap: wrap;
  gap: 14rpx;
  margin: 18rpx 0;
}
.source-row text {
  padding: 12rpx 18rpx;
  border-radius: 30rpx;
  background: #f2f3ee;
  color: #7e887e;
  font-size: 23rpx;
}
.source-row .selected {
  background: #e2ebe1;
  color: #46624d;
}
.source-label {
  padding-left: 0 !important;
  background: transparent !important;
  color: #252b25 !important;
  font-weight: 600;
}
.status-card {
  margin-top: 28rpx;
  padding: 32rpx;
  color: #68756a;
  line-height: 1.6;
}
.manual-button {
  margin-top: 20rpx;
}
.save-error {
  display: block;
  margin: 20rpx 0;
  color: #a64b42;
  font-size: 24rpx;
}
.photo-card.disabled {
  opacity: 0.6;
}
</style>
