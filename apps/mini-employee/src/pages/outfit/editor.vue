<script setup lang="ts">
import type { GarmentTaxonomy } from '@/api/taxonomy'
import type { OutfitTask } from '@/api/outfit'
import { createOutfitGeneration, getOutfitGeneration, saveOutfit } from '@/api/outfit'
import { getGarmentTaxonomy } from '@/api/taxonomy'
import { requireBusinessAccess } from '@/router/access'
import GarmentImage from '@/components/GarmentImage.vue'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { outfitDraft, planGenderLabels } from './draft'
import { outfitError } from './errors'
import { planInput, resolvePlanItems } from './plan'
import type { PlanPiece } from './plan'
import { outfitStyleOptions } from './style-options'
import {
  getOutfitSessionSnapshot,
  readPlanTaskRecovery,
  writePlanTaskRecovery,
} from './session'

definePage({ style: { navigationBarTitleText: '智能穿搭', navigationBarBackgroundColor: '#f1f1f1' } })

const taxonomy = reactive({
  data: null as GarmentTaxonomy | null,
  loading: false,
  error: '',
})
const sessionKey = computed(() => {
  const scope = getOutfitSessionSnapshot()
  return scope ? `${scope.employeeId}:${scope.storeId}:${scope.accessToken}` : ''
})
const draft = outfitDraft(sessionKey.value, () => sessionKey.value)
const busy = ref(false)
const saving = ref(false)
const restoring = ref(false)
const saved = ref(false)
const conditionsExpanded = ref(false)
const error = ref('')
const saveError = ref('')
const task = ref<OutfitTask | null>(null)
const pieces = ref<PlanPiece[]>([])
const taskId = ref(0)
const outfitId = ref(0)
const createUncertain = ref(false)
const visible = ref(false)
let revision = 0
let taxonomyGeneration = 0
let timer: ReturnType<typeof setTimeout> | undefined
let polling = false

function invalidate() {
  revision++
  if (timer)
    clearTimeout(timer)
  timer = undefined
}

function pieceImages() {
  return pieces.value.map(piece => piece.image_ref)
}

function persistRecovery() {
  const scope = getOutfitSessionSnapshot()
  if (!scope)
    return
  writePlanTaskRecovery(scope, {
    taskId: taskId.value,
    outfitId: outfitId.value,
    createUncertain: createUncertain.value,
  })
}

watch(sessionKey, () => {
  invalidate()
  taxonomyGeneration++
  taxonomy.data = null
  taxonomy.loading = false
  taxonomy.error = ''
  task.value = null
  pieces.value = []
  taskId.value = 0
  outfitId.value = 0
  createUncertain.value = false
  saved.value = false
  busy.value = false
  saving.value = false
  restoring.value = false
  error.value = ''
  saveError.value = ''
}, { flush: 'sync' })

async function loadTaxonomy() {
  if (taxonomy.loading || !sessionKey.value)
    return
  const start = sessionKey.value
  const current = ++taxonomyGeneration
  taxonomy.loading = true
  taxonomy.error = ''
  try {
    const data = await getGarmentTaxonomy()
    if (current === taxonomyGeneration && sessionKey.value === start)
      taxonomy.data = data
  }
  catch (e) {
    if (current === taxonomyGeneration && sessionKey.value === start)
      taxonomy.error = outfitError(e, '衣物分类规则加载失败，请稍后重试')
  }
  finally {
    if (current === taxonomyGeneration)
      taxonomy.loading = false
  }
}

function networkUncertain(e: unknown) {
  const code = e as { code?: number, statusCode?: number }
  return ![401, 403, 404, 422, 429].includes(code?.code || code?.statusCode || 0)
}

async function persistResult(id: number, result: NonNullable<OutfitTask['result']>) {
  if (saving.value)
    return
  saving.value = true
  saveError.value = ''
  const start = sessionKey.value
  const current = revision
  const target = outfitId.value || result.outfit_id || 0
  try {
    if (!target)
      throw new Error('方案编号无效，无法自动保存')
    const response = await saveOutfit(target)
    if (sessionKey.value !== start)
      return
    if (response.outfit_id !== target || response.status !== 'saved')
      throw new Error('保存结果无法确认，请重试')
    if (current === revision && taskId.value === id) {
      saved.value = true
      createUncertain.value = false
      persistRecovery()
    }
  }
  catch (e) {
    if (current === revision && sessionKey.value === start)
      saveError.value = outfitError(e, '方案自动保存失败，请重试')
  }
  finally {
    if (sessionKey.value === start)
      saving.value = false
  }
}

async function poll() {
  if (!visible.value || !taskId.value || !sessionKey.value || polling)
    return
  if (timer)
    clearTimeout(timer)
  timer = undefined
  polling = true
  restoring.value = !task.value
  const current = revision
  const start = sessionKey.value
  const id = taskId.value
  try {
    const result = await getOutfitGeneration(id)
    if (current !== revision || sessionKey.value !== start || taskId.value !== id)
      return
    task.value = result
    pieces.value = []
    error.value = ''
    if (result.status === 'succeeded' && result.result) {
      const scope = getOutfitSessionSnapshot()
      if (!scope)
        return
      const resolved = await resolvePlanItems(result.result.items, scope.storeId)
      if (current !== revision || sessionKey.value !== start || taskId.value !== id)
        return
      pieces.value = resolved
      outfitId.value = result.outfit_id || result.result.outfit_id || 0
      persistRecovery()
      void persistResult(id, result.result)
    }
    if (result.status === 'pending' || result.status === 'processing')
      timer = setTimeout(poll, 3000)
  }
  catch (e) {
    if (current === revision && sessionKey.value === start)
      error.value = outfitError(e, '查询任务失败，请重试')
  }
  finally {
    polling = false
    restoring.value = false
    if (current !== revision && visible.value && taskId.value && sessionKey.value)
      void poll()
  }
}

async function submit() {
  if (busy.value || saving.value || createUncertain.value || taskPending())
    return
  if (!requireBusinessAccess())
    return
  busy.value = true
  const start = sessionKey.value
  error.value = ''
  saveError.value = ''
  let posting = false
  try {
    let input
    try {
      input = planInput(draft)
    }
    catch (e) {
      conditionsExpanded.value = true
      throw e
    }
    if (!start || sessionKey.value !== start)
      return
    posting = true
    const created = await createOutfitGeneration(input)
    if (sessionKey.value !== start)
      return
    taskId.value = created.task_id
    outfitId.value = 0
    createUncertain.value = false
    saved.value = false
    saveError.value = ''
    task.value = {
      task_id: created.task_id,
      status: created.status,
      outfit_id: null,
      summary: '',
      result: null,
      error_code: null,
      error_message: null,
    }
    pieces.value = []
    persistRecovery()
    if (visible.value)
      void poll()
  }
  catch (e) {
    if (sessionKey.value !== start)
      return
    const code = e as { code?: number, statusCode?: number }
    if (posting && networkUncertain(e)) {
      createUncertain.value = true
      persistRecovery()
    }
    error.value = outfitError(e, '提交失败，请检查网络后重试')
    if (posting && (code?.code === 422 || code?.statusCode === 422))
      error.value += ' 请检查条件。'
    else if (posting && networkUncertain(e))
      error.value += ' 网络中断时任务可能已创建，请先检查方案列表，避免重复生成。'
  }
  finally {
    if (sessionKey.value === start)
      busy.value = false
  }
}

function recoverCreate() {
  uni.showModal({
    title: '确认恢复',
    content: '请先在“我的搭配”检查方案列表。若没有本次方案，再继续；若已有方案，请不要重复创建。',
    success: (result) => {
      if (!result.confirm)
        return
      createUncertain.value = false
      persistRecovery()
      const value = task.value?.result
      if (value && taskId.value)
        void persistResult(taskId.value, value)
    },
  })
}

function retrySave() {
  const value = task.value?.result
  if (value && taskId.value)
    void persistResult(taskId.value, value)
}

function openMannequin() {
  if (saved.value && outfitId.value)
    uni.navigateTo({ url: `/pages/outfit/detail?id=${outfitId.value}` })
}

function openTryOn() {
  if (saved.value && outfitId.value)
    uni.navigateTo({ url: `/pages/try-on/index?outfit_id=${outfitId.value}` })
}

function taskPending() {
  return task.value?.status === 'pending' || task.value?.status === 'processing'
}

onLoad(() => {
  void loadTaxonomy()
})

onShow(() => {
  visible.value = true
  if (!requireBusinessAccess()) {
    visible.value = false
    return
  }
  void loadTaxonomy()
  const scope = getOutfitSessionSnapshot()
  if (!scope)
    return
  const record = readPlanTaskRecovery(scope)
  if (!record)
    return
  taskId.value = record.taskId
  outfitId.value = record.outfitId
  createUncertain.value = record.createUncertain
  if (record.taskId)
    void poll()
})

onHide(() => {
  visible.value = false
  invalidate()
})

onUnload(() => {
  visible.value = false
  invalidate()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <view class="rounded-[18rpx] bg-white p-4">
      <view class="flex items-center justify-between gap-3">
        <view>
          <text class="block text-[34rpx] font-semibold">本次搭配条件</text>
          <text class="mt-1 block text-[22rpx] text-[#68756a]">固定从门店衣橱生成</text>
        </view>
        <wd-button size="small" plain :disabled="busy || saving" @click="conditionsExpanded = !conditionsExpanded">
          {{ conditionsExpanded ? '收起条件' : '展开条件' }}
        </wd-button>
      </view>
      <view v-if="conditionsExpanded" class="mt-3">
        <view>
          <text class="mb-1 block text-[25rpx]">场合 *</text>
          <TaxonomySingleSelect v-model="draft.occasionId" :options="taxonomy.data?.occasions ?? []" :disabled="busy || saving" />
        </view>
        <text v-if="taxonomy.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
        <view v-else-if="taxonomy.error" class="mt-2 flex items-center gap-2">
          <text class="text-[22rpx] text-[#b54747]">{{ taxonomy.error }}</text>
          <wd-button size="small" plain @click="loadTaxonomy">
            重试
          </wd-button>
        </view>
        <view class="mt-4">
          <text class="mb-1 block text-[25rpx]">方案类型 *</text>
          <wd-radio-group v-model="draft.planGender" :disabled="busy || saving" direction="horizontal">
            <wd-radio v-for="(label, value) in planGenderLabels" :key="value" :value="value">
              {{ label }}
            </wd-radio>
          </wd-radio-group>
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">风格（选填）</text>
          <view class="flex flex-wrap gap-1">
            <wd-button size="small" :disabled="busy || saving" :type="draft.style === '' ? 'primary' : 'default'" :variant="draft.style === '' ? 'base' : 'plain'" @click="draft.style = ''">
              不限
            </wd-button>
            <wd-button v-for="option in outfitStyleOptions" :key="option.value" size="small" :disabled="busy || saving" :type="draft.style === option.value ? 'primary' : 'default'" :variant="draft.style === option.value ? 'base' : 'plain'" @click="draft.style = option.value">
              {{ option.label }}
            </wd-button>
          </view>
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">季节</text>
          <TaxonomyMultiSelect v-model="draft.seasonIds" :options="taxonomy.data?.seasons ?? []" :disabled="busy || saving" show-empty empty-label="不限" />
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">排除颜色</text>
          <TaxonomyMultiSelect v-model="draft.excludedColorIds" :options="taxonomy.data?.colors ?? []" :disabled="busy || saving" show-empty empty-label="不排除" />
        </view>
      </view>
    </view>

    <text v-if="error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ error }}</text>

    <wd-button
      class="mt-4 w-full"
      type="primary"
      :disabled="busy || saving || createUncertain || taskPending()"
      :loading="busy"
      @click="submit"
    >
      一键智能穿搭
    </wd-button>

    <view v-if="createUncertain" class="mt-3 rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#b54747]">网络状态不确定，本次任务可能已创建。请先检查“我的搭配”，避免重复生成。</text>
      <wd-button class="mt-3" size="small" variant="plain" @click="recoverCreate">
        已检查方案列表，{{ task?.result ? '重新保存' : '重新生成' }}
      </wd-button>
    </view>

    <view v-if="taskId && !task?.result && (restoring || taskPending())" class="mt-4 flex justify-center rounded-[18rpx] bg-white p-6">
      <wd-loading type="wave" size="56" color="#4f6f52" text="正在智能生成穿搭…" />
    </view>

    <view v-if="task?.status === 'failed'" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block">{{ task.error_message || '生成失败，请修改条件后重试。' }}</text>
      <wd-button class="mt-3" size="small" variant="plain" :disabled="polling" @click="poll">
        刷新状态 / 重试查询
      </wd-button>
    </view>

    <view v-if="task?.result" class="mt-4 rounded-[18rpx] bg-white p-4">
      <text class="block text-[34rpx] font-semibold">智能穿搭方案</text>
      <text v-if="saving" class="mt-2 block text-[23rpx] text-[#68756a]">正在自动保存方案…</text>
      <text v-if="saveError" class="mt-2 block text-[24rpx] text-[#b54747]">{{ saveError }}</text>
      <view v-if="pieces.length" class="grid grid-cols-2 mt-3 gap-2">
        <view v-for="piece in pieces" :key="piece.id" class="h-[220rpx]">
          <GarmentImage :path="piece.image_ref" :preview-paths="pieceImages()" />
        </view>
      </view>
      <text class="mt-3 block text-[25rpx]">{{ task.result.description }}</text>
      <view v-if="saved" class="mt-4 flex gap-3">
        <wd-button class="flex-1" variant="plain" @click="openMannequin">
          假人穿搭
        </wd-button>
        <wd-button class="flex-1" variant="plain" @click="openTryOn">
          虚拟试穿
        </wd-button>
      </view>
      <wd-button v-if="saveError && taskId && !createUncertain" class="mt-3" size="small" variant="plain" :disabled="saving" @click="retrySave">
        重试自动保存
      </wd-button>
    </view>
  </view>
</template>
