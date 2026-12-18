<script setup lang="ts">
import type { GarmentAttributes } from '@/api/wardrobe'
import { confirmRecognitionGarment, createWardrobeGarment, getWardrobeGarment, updateWardrobeGarment } from '@/api/wardrobe'
import { IMAGE_PRIVACY_NOTICE } from '@/api/customer-image'
import { useCustomerImage } from '@/hooks/useCustomerImage'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import GarmentImage from './components/GarmentImage.vue'
import { changedAttributes, formAttributes, garmentForm, garmentGenderLabels, topRoleLabels } from './garment-form'
import { wardrobeError } from './wardrobe-state'
import { createRecognitionState, ensureRecognitionSessionCleanup } from './recognition-state'

definePage({ style: { navigationBarTitleText: '记录衣物', navigationBarBackgroundColor: '#f1f1f1' } })

const tokenStore = useTokenStore()
const userStore = useUserStore()
const session = computed(() => tokenStore.hasLogin ? tokenStore.validToken : '')
const isEditing = ref(false)
const image = useCustomerImage(() => !isEditing.value)
const form = reactive(garmentForm())
const taxonomy = useTaxonomy(() => session.value)
const taxonomyState = taxonomy.state
const selectedCategory = computed(() => taxonomyState.data?.categories.find(item => item.id === form.category_id) ?? null)
const subcategoryOptions = computed(() => selectedCategory.value?.subcategories ?? [])
const topRoleAllowed = computed(() => selectedCategory.value?.code === 'tops' || selectedCategory.value?.code === 'outerwear')
const imageRef = ref<string | null>(null)
const original = ref<GarmentAttributes | null>(null)
const source = ref('')
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const ready = ref(false)
let id = 0
let revision = 0
let pageVisible = false

const recognition = createRecognitionState(
  () => ({ token: session.value, owner: userStore.userInfo?.id ?? 0 }),
  (result, path) => {
    Object.assign(form, {
      category_id: result.attributes.category_id,
      subcategory_id: result.attributes.subcategory_id,
      color_id: result.attributes.color_id,
      secondary_color_id: result.attributes.secondary_color_id,
      pattern_id: result.attributes.pattern_id,
      gender: result.attributes.gender ?? '',
      top_role: result.attributes.top_role ?? '',
      season_ids: [...result.attributes.season_ids],
      occasion_ids: [...result.attributes.occasion_ids],
    })
    image.reset()
    imageRef.value = path
    source.value = 'recognition'
  },
)
ensureRecognitionSessionCleanup(() => ({ token: tokenStore.hasLogin ? tokenStore.validToken : '', owner: userStore.userInfo?.id ?? 0 }))
const formLocked = computed(() => saving.value || recognition.state.creating
  || (!!recognition.state.taskId && recognition.state.status !== 'succeeded'))
const submitLocked = computed(() => formLocked.value
  || ['choosing', 'validating', 'ready', 'uploading'].includes(image.state.status))
const hasRetainedImage = computed(() => image.state.status === 'succeeded'
  || !!recognition.state.imageRef || !!imageRef.value)
function syncCategory() {
  if (!taxonomyState.data)
    return
  if (form.subcategory_id !== null && !subcategoryOptions.value.some(option => option.id === form.subcategory_id))
    form.subcategory_id = null
  if (!topRoleAllowed.value && form.top_role)
    form.top_role = ''
}
watch([() => form.category_id, () => taxonomyState.data], syncCategory, { flush: 'sync' })

function clearForIdentityChange() {
  revision++
  taxonomy.reset()
  recognition.clear()
  Object.assign(form, garmentForm())
  imageRef.value = null
  original.value = null
  source.value = ''
  loading.value = false
  saving.value = false
  ready.value = false
  error.value = '登录状态已变更，请返回后重试'
}
watch(session, clearForIdentityChange, { flush: 'sync' })
watch(() => userStore.userInfo?.id, (owner, previous) => {
  if (previous && owner !== previous)
    clearForIdentityChange()
  else if (!previous && owner && pageVisible && !isEditing.value)
    recognition.show()
}, { flush: 'sync' })

onLoad((query) => {
  isEditing.value = query?.id !== undefined
  const rawId = query?.id
  id = typeof rawId === 'string' && /^[1-9]\d*$/.test(rawId) ? Number(rawId) : 0
  if (isEditing.value)
    void load()
  else
    ready.value = !!session.value
  if (!session.value)
    error.value = '请先登录'
})

onShow(() => {
  pageVisible = true
  if (session.value)
    void taxonomy.load()
  if (!isEditing.value)
    recognition.show()
})
onHide(() => {
  pageVisible = false
  recognition.hide()
})

async function load() {
  const current = ++revision
  const token = session.value
  ready.value = false
  error.value = ''
  if (!Number.isSafeInteger(id) || id <= 0 || !token) {
    error.value = token ? '衣物编号无效' : '请先登录'
    return
  }
  loading.value = true
  try {
    await taxonomy.load()
    const garment = await getWardrobeGarment(id)
    if (current !== revision || token !== session.value)
      return
    if (!taxonomyState.data) {
      error.value = taxonomyState.error || '分类规则加载失败，请稍后重试'
      return
    }
    Object.assign(form, garmentForm(garment))
    imageRef.value = garment.image_ref
    source.value = garment.source
    original.value = formAttributes(form, imageRef.value, taxonomyState.data)
    ready.value = true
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

function chooseImage() {
  if (saving.value || recognition.state.creating)
    return
  recognition.clear()
  source.value = ''
  imageRef.value = null
  image.choose()
}

function removeImage() {
  image.reset()
  imageRef.value = null
  recognition.clear()
  source.value = ''
}

function manualEntry() {
  if (recognition.state.status !== 'failed')
    return
  if (recognition.state.imageRef)
    imageRef.value = recognition.state.imageRef
  image.reset()
  recognition.clear()
  source.value = ''
}

async function save() {
  if (saving.value || !ready.value || !session.value)
    return
  if (recognition.state.creating || (recognition.state.taskId && recognition.state.status !== 'succeeded')) {
    error.value = '请等待识别完成，或先转为手动录入'
    return
  }
  if (image.state.status !== 'empty' && image.state.status !== 'succeeded') {
    error.value = '请先完成图片上传，或取消选择'
    return
  }
  if (!taxonomyState.data) {
    error.value = taxonomyState.error || '分类规则加载中，请稍候'
    return
  }
  let attributes: GarmentAttributes
  try {
    attributes = formAttributes(form, image.state.status === 'succeeded' ? image.state.imagePath : imageRef.value, taxonomyState.data)
  }
  catch (reason) {
    error.value = reason instanceof Error ? reason.message : '请检查填写内容'
    return
  }
  if (!isEditing.value && !attributes.image_ref) {
    error.value = '请先选择并上传衣物照片'
    return
  }
  const token = session.value
  const current = revision
  saving.value = true
  error.value = ''
  try {
    if (isEditing.value && original.value) {
      const changes = changedAttributes(attributes, original.value)
      if (Object.keys(changes).length)
        await updateWardrobeGarment(id, changes)
    }
    else if (recognition.state.taskId) {
      await confirmRecognitionGarment(attributes, recognition.state.taskId)
    }
    else {
      await createWardrobeGarment(attributes)
    }
    if (current === revision && token === session.value) {
      if (recognition.state.taskId)
        recognition.clear()
      ready.value = false
      uni.showToast({ title: '保存成功', icon: 'success' })
      uni.navigateBack()
    }
  }
  catch (reason) {
    if (current === revision && token === session.value)
      error.value = `${wardrobeError(reason)}；如结果不确定，请先返回衣橱确认是否已保存，识别任务不能重复入橱`
  }
  finally {
    if (current === revision)
      saving.value = false
  }
}
watch(() => image.state.status, (status) => {
  if (isEditing.value)
    return
  if (status === 'ready')
    image.upload()
  else if (status === 'succeeded' && image.state.recognitionTask && image.state.imagePath)
    recognition.attach(image.state.recognitionTask, image.state.imagePath)
  else if (status === 'succeeded' && !recognition.state.taskId && image.state.imagePath)
    void recognition.start(image.state.imagePath)
})
onUnmounted(() => {
  revision++
  recognition.hide()
})
</script>

<template>
  <view class="min-h-screen px-4 pb-28 pt-5 text-[#252b25]">
    <text class="block text-[40rpx] font-semibold">{{ isEditing ? '编辑衣物' : '记录一件衣物' }}</text>
    <view v-if="loading" class="py-8 text-center">
      加载中…
    </view>
    <view v-else-if="!ready" class="py-8 text-center">
      <text class="block">{{ error }}</text>
      <wd-button v-if="isEditing && session" class="mt-4" plain @click="load">
        重试
      </wd-button>
    </view>
    <template v-else>
      <text class="mt-2 block text-[24rpx] text-[#818a81]">分类和标签来自当前发布规则；新建需上传照片并选择分类。</text>
      <text v-if="taxonomyState.loading" class="mt-2 block text-[23rpx] text-[#818a81]">分类规则加载中…</text>
      <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
        <text class="text-[23rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
        <wd-button size="small" plain @click="taxonomy.load(true)">
          重试
        </wd-button>
      </view>
      <view class="mt-5 h-[300rpx]">
        <image v-if="image.state.localPath" class="h-full w-full rounded-[18rpx]" :src="image.state.localPath" mode="aspectFill" />
        <GarmentImage v-else :path="recognition.state.imageRef || imageRef" />
      </view>
      <text class="mt-2 block text-[22rpx] text-[#818a81]">{{ IMAGE_PRIVACY_NOTICE }}</text>
      <view class="mt-3 flex flex-wrap gap-2">
        <wd-button size="small" plain :disabled="saving || recognition.state.creating" @click="chooseImage">
          选择照片
        </wd-button>
        <wd-button v-if="hasRetainedImage" size="small" plain :disabled="saving || recognition.state.creating" @click="removeImage">
          移除照片
        </wd-button>
      </view>
      <view v-if="image.state.status === 'uploading'" class="mt-2 flex items-center gap-2 text-[23rpx]">
        <view class="loading-spinner" aria-hidden="true" />
        <text>上传中 {{ image.state.progress }}%</text>
      </view>
      <text v-else-if="image.state.status === 'succeeded'" class="mt-2 block text-[23rpx]">图片已上传，保存后生效</text>
      <text v-else-if="image.state.error" class="mt-2 block text-[23rpx] text-red-600">{{ image.state.error }}</text>
      <view v-if="!isEditing" class="mt-5 rounded-[18rpx] bg-white p-4">
        <text class="block text-[26rpx] font-semibold">单件衣物识别</text>
        <text class="mt-2 block text-[23rpx]">请先选择并上传一张单件衣物照片。结果仅为候选，确认前不会入橱。</text>
        <view v-if="recognition.state.creating || (!recognition.state.queryPaused && (recognition.state.status === 'pending' || recognition.state.status === 'processing'))" class="mt-2 flex items-center gap-2 text-[23rpx]" role="status">
          <view class="loading-spinner" aria-hidden="true" />
          <text>{{ recognition.state.creating ? '正在创建识别任务…' : recognition.state.status === 'pending' ? '识别任务排队中…' : '正在识别衣物属性…' }}</text>
        </view>
        <text v-if="recognition.state.status" class="mt-2 block text-[23rpx]">
          任务状态：{{ { pending: '等待中', processing: '识别中', succeeded: '已完成，待确认', failed: '识别失败' }[recognition.state.status] }}
        </text>
        <text v-if="recognition.state.status === 'succeeded'" class="mt-2 block text-[23rpx]">候选属性均需人工复核，可修改后确认；品牌、尺码和价格不从照片推断。</text>
        <text v-if="recognition.state.status === 'succeeded' && recognition.state.result" class="mt-2 block text-[23rpx]">
          候选置信度：分类 {{ Math.round(recognition.state.result.confidence.category * 100) }}%；
          主色 {{ Math.round(recognition.state.result.confidence.color * 100) }}%；
          图案 {{ Math.round(recognition.state.result.confidence.pattern * 100) }}%；
          适用性别 {{ Math.round((recognition.state.result.confidence.gender ?? 0) * 100) }}%；
          上身角色 {{ Math.round((recognition.state.result.confidence.top_role ?? 0) * 100) }}%；
          季节 {{ Math.round(recognition.state.result.confidence.seasons * 100) }}%；
          场合 {{ Math.round(recognition.state.result.confidence.occasions * 100) }}%
          （{{ recognition.state.result.needs_review ? '建议逐项复核' : '可复核确认' }}）
        </text>
        <text v-if="recognition.state.error" class="mt-2 block text-[23rpx] text-red-600">{{ recognition.state.error }}</text>
        <text v-if="recognition.state.storageWarning" class="mt-2 block text-[23rpx] text-red-600">{{ recognition.state.storageWarning }}</text>
        <view class="mt-3 flex flex-wrap gap-2">
          <wd-button v-if="recognition.state.queryPaused && recognition.state.taskId" size="small" plain :disabled="saving" @click="recognition.resume">
            继续查询
          </wd-button>
          <wd-button v-if="recognition.state.status === 'failed'" size="small" plain :disabled="saving || recognition.state.creating" @click="recognition.start(recognition.state.imageRef || image.state.imagePath)">
            {{ recognition.state.creating ? '创建中…' : '重试识别' }}
          </wd-button>
          <wd-button v-if="recognition.state.status === 'failed'" size="small" plain :disabled="saving || recognition.state.creating" @click="manualEntry">
            转手动录入
          </wd-button>
        </view>
      </view>
      <view class="mt-6 overflow-hidden rounded-[18rpx] bg-white px-4">
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">分类 *</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.category_id" :options="taxonomyState.data?.categories ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">二级分类</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.subcategory_id" :options="subcategoryOptions" :disabled="formLocked || !selectedCategory" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">主色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.color_id" :options="taxonomyState.data?.colors ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">辅色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.secondary_color_id" :options="taxonomyState.data?.colors ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">图案</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomySingleSelect v-model="form.pattern_id" :options="taxonomyState.data?.patterns ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">适用性别</text>
          <view class="garment-form-field-content mt-2 w-full">
            <view class="flex flex-wrap justify-start gap-1">
              <wd-button size="small" :disabled="formLocked" :type="form.gender === '' ? 'primary' : 'default'" :variant="form.gender === '' ? 'base' : 'plain'" @click="form.gender = ''">
                未设置
              </wd-button>
              <wd-button v-for="(label, value) in garmentGenderLabels" :key="value" size="small" :disabled="formLocked" :type="form.gender === value ? 'primary' : 'default'" :variant="form.gender === value ? 'base' : 'plain'" @click="form.gender = value">
                {{ label }}
              </wd-button>
            </view>
          </view>
        </view>
        <view v-if="topRoleAllowed" class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">上身角色</text>
          <view class="garment-form-field-content mt-2 w-full">
            <view class="flex flex-wrap justify-start gap-1">
              <wd-button size="small" :disabled="formLocked" :type="form.top_role === '' ? 'primary' : 'default'" :variant="form.top_role === '' ? 'base' : 'plain'" @click="form.top_role = ''">
                未设置
              </wd-button>
              <wd-button v-for="(label, value) in topRoleLabels" :key="value" size="small" :disabled="formLocked" :type="form.top_role === value ? 'primary' : 'default'" :variant="form.top_role === value ? 'base' : 'plain'" @click="form.top_role = value">
                {{ label }}
              </wd-button>
            </view>
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">季节</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomyMultiSelect v-model="form.season_ids" :options="taxonomyState.data?.seasons ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">场合</text>
          <view class="garment-form-field-content mt-2 w-full">
            <TaxonomyMultiSelect v-model="form.occasion_ids" :options="taxonomyState.data?.occasions ?? []" :disabled="formLocked" />
          </view>
        </view>
        <view class="garment-form-field border-b border-[#f0f1ec] py-3">
          <text class="garment-form-field-title block text-[25rpx]">来源</text>
          <text class="garment-form-field-content mt-2 block w-full text-[24rpx] text-[#68756a]">{{ source === 'recognition' ? '识别录入' : '手动录入' }}</text>
        </view>
        <view class="garment-form-field py-3">
          <text class="garment-form-field-title block text-[25rpx]">备注</text>
          <view class="garment-form-field-content mt-2 w-full">
            <textarea v-model="form.notes" :disabled="formLocked" :maxlength="5000" placeholder="可选" auto-height />
          </view>
        </view>
      </view>
      <text v-if="error" class="mt-4 block text-[24rpx] text-red-600">{{ error }}</text>
      <wd-button class="mt-6 w-full" type="primary" size="large" round :loading="saving" :disabled="submitLocked" @click="save">
        {{ saving ? '保存中…' : recognition.state.status === 'succeeded' ? '确认并入橱' : '保存衣物' }}
      </wd-button>
    </template>
  </view>
</template>

<style scoped>
.loading-spinner {
  width: 28rpx;
  height: 28rpx;
  flex: 0 0 28rpx;
  border: 3rpx solid #d7dfd6;
  border-top-color: #435b49;
  border-radius: 50%;
  animation: loading-spin 0.8s linear infinite;
}

@keyframes loading-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
