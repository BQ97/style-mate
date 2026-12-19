<script setup lang="ts">
import type { PlanGender, SelectedPiece } from './draft'
import type { PlanTask } from '@/api/outfit'
import { createOutfit, createPlan, getDailyUsage, getPlan, saveOutfit } from '@/api/outfit'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import { useOutfitTaskStore } from '@/store/outfit-task'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { outfitDraft, planGenderLabels, setPlanGender } from './draft'
import { outfitError } from './errors'
import { planInput, resolvePlanItems } from './plan'
import { outfitStyleOptions } from './style-options'

definePage({ style: { navigationBarTitleText: '智能穿搭', navigationBarBackgroundColor: '#f1f1f1' } })

const token = useTokenStore()
const user = useUserStore()
const local = useOutfitTaskStore()
const session = () => token.hasLogin ? token.validToken : ''
const draft = outfitDraft(session(), session)
const taxonomy = useTaxonomy(session)
const taxonomyState = taxonomy.state
const busy = ref(false)
const saving = ref(false)
const restoring = ref(false)
const saved = ref(false)
const conditionsExpanded = ref(false)
const error = ref('')
const usage = ref<Awaited<ReturnType<typeof getDailyUsage>> | null>(null)
const task = ref<PlanTask | null>(null)
const pieces = ref<SelectedPiece[]>([])
function pieceImages() {
  return pieces.value.map(piece => piece.image_ref)
}
const isTryOn = ref(false)
const visible = ref(false)
let revision = 0
let timer: ReturnType<typeof setTimeout> | undefined
let polling = false
let persisting = false

function invalidate() {
  revision++
  if (timer)
    clearTimeout(timer)
  timer = undefined
}

watch(session, (value) => {
  invalidate()
  taxonomy.reset()
  outfitDraft(value)
  task.value = null
  pieces.value = []
  saved.value = false
  usage.value = null
  error.value = ''
  busy.value = false
  saving.value = false
  restoring.value = false
}, { flush: 'sync' })

async function identity() {
  if (!token.ensureValidSession())
    return false
  const start = session()
  if (!user.userInfo)
    await user.fetchUserInfo()
  if (!start || session() !== start || !user.userInfo?.id)
    return false
  return local.bind(user.userInfo.id)
}

async function refreshUsage(start: string) {
  try {
    const value = await getDailyUsage()
    if (session() === start && visible.value)
      usage.value = value
  }
  catch {
    if (session() === start && visible.value)
      usage.value = null
  }
}

function networkUncertain(e: unknown) {
  const code = e as { code?: number, statusCode?: number }
  return ![401, 403, 404, 422, 429].includes(code?.code || code?.statusCode || 0)
}

async function persistResult(taskId: number, result: NonNullable<PlanTask['result']>) {
  if (persisting)
    return
  persisting = true
  saving.value = true
  const start = session()
  const current = revision
  error.value = ''
  try {
    if (!await identity() || !start || session() !== start)
      return
    if (!local.outfitId) {
      let created: Awaited<ReturnType<typeof createOutfit>>
      try {
        created = await createOutfit(result)
      }
      catch (e) {
        if (networkUncertain(e))
          local.setCreateUncertain(true)
        throw e
      }
      if (current !== revision || session() !== start)
        return
      local.setOutfitId(created.outfit.id)
    }
    await saveOutfit(local.outfitId)
    if (current !== revision || session() !== start || local.taskId !== taskId)
      return
    local.setCreateUncertain(false)
    saved.value = true
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = outfitError(e, '方案自动保存失败，请重试')
  }
  finally {
    persisting = false
    if (session() === start)
      saving.value = false
  }
}

async function poll() {
  if (!visible.value || !local.taskId || !session() || polling)
    return
  if (timer)
    clearTimeout(timer)
  timer = undefined
  polling = true
  restoring.value = !task.value
  const current = revision
  const start = session()
  const id = local.taskId
  try {
    const result = await getPlan(id)
    if (current !== revision || session() !== start || local.taskId !== id)
      return
    task.value = result
    pieces.value = []
    error.value = ''
    if (result.status === 'succeeded' && result.result) {
      const resolved = await resolvePlanItems(result.result.items)
      if (current !== revision || session() !== start || local.taskId !== id)
        return
      pieces.value = resolved
      void persistResult(id, result.result)
    }
    if (result.status === 'pending' || result.status === 'processing')
      timer = setTimeout(poll, 3000)
    else
      void refreshUsage(start)
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = outfitError(e, '查询任务失败，请重试')
  }
  finally {
    polling = false
    restoring.value = false
    if (current !== revision && visible.value && local.taskId && session())
      void poll()
  }
}

onLoad((query) => {
  isTryOn.value = query?.mode === 'try-on'
  if (isTryOn.value)
    uni.redirectTo({ url: '/pages/try-on/index' })
})

onShow(async () => {
  visible.value = true
  void taxonomy.load()
  if (isTryOn.value)
    return
  try {
    if (!await identity() || !visible.value)
      return
    if (!draft.planGender && user.userInfo?.gender)
      setPlanGender(user.userInfo.gender)
    void refreshUsage(session())
    if (local.taskId)
      void poll()
  }
  catch (e) {
    error.value = outfitError(e, '读取账户失败，请重试')
  }
})

onHide(() => {
  visible.value = false
  invalidate()
})

onUnload(() => {
  visible.value = false
  invalidate()
})

function choosePlanGender(value: PlanGender) {
  setPlanGender(value)
}

async function submit() {
  if (busy.value || saving.value || local.createUncertain || task.value?.status === 'pending' || task.value?.status === 'processing')
    return
  busy.value = true
  const start = session()
  const current = revision
  let posting = false
  error.value = ''
  try {
    let input
    try {
      input = planInput(draft)
    }
    catch (e) {
      conditionsExpanded.value = true
      throw e
    }
    if (!await identity() || !start || session() !== start)
      return
    posting = true
    const id = await createPlan(input)
    if (session() !== start)
      return
    local.setTaskId(id)
    local.setOutfitId(0)
    local.setCreateUncertain(false)
    saved.value = false
    task.value = { task_id: id, status: 'pending', result: null, error_code: null, error_message: null }
    pieces.value = []
    if (visible.value) {
      void refreshUsage(start)
      void poll()
    }
  }
  catch (e) {
    if (current !== revision || session() !== start)
      return
    const code = e as { code?: number, statusCode?: number }
    if (posting && networkUncertain(e))
      local.setCreateUncertain(true)
    if (code?.code === 429 || code?.statusCode === 429)
      void refreshUsage(start)
    error.value = outfitError(e, '提交失败，请检查网络后重试')
    if (posting && (code?.code === 422 || code?.statusCode === 422))
      error.value += ' 请检查条件。'
    else if (posting && networkUncertain(e))
      error.value += ' 网络中断时任务可能已创建，请先检查方案列表，避免重复生成。'
  }
  finally {
    if (session() === start)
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
      local.setCreateUncertain(false)
      const resultValue = task.value?.result
      if (resultValue && local.taskId)
        void persistResult(local.taskId, resultValue)
    },
  })
}

function retrySave() {
  const resultValue = task.value?.result
  if (resultValue && local.taskId)
    void persistResult(local.taskId, resultValue)
}

function openMannequin() {
  if (saved.value && local.outfitId)
    uni.navigateTo({ url: `/pages/outfit/saved-detail?id=${local.outfitId}` })
}

function openTryOn() {
  if (saved.value && local.outfitId)
    uni.navigateTo({ url: `/pages/try-on/index?outfit_id=${local.outfitId}` })
}

function taskPending() {
  return task.value?.status === 'pending' || task.value?.status === 'processing'
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <view v-if="isTryOn" class="rounded-[18rpx] bg-white p-4">
      虚拟试穿暂未接入。
    </view>
    <template v-else>
      <view class="rounded-[18rpx] bg-white p-4">
        <view class="flex items-center justify-between gap-3">
          <view>
            <text class="block text-[34rpx] font-semibold">本次搭配条件</text>
            <text class="mt-1 block text-[22rpx] text-[#68756a]">固定从个人衣橱生成</text>
          </view>
          <wd-button size="small" plain :disabled="busy || saving" @click="conditionsExpanded = !conditionsExpanded">
            {{ conditionsExpanded ? '收起条件' : '展开条件' }}
          </wd-button>
        </view>
        <text class="mt-2 block text-[23rpx] text-[#68756a]">搭配与试穿共享每日免费次数，失败不计。{{ usage ? `今日剩余 ${usage.remaining}/${usage.limit} 次，按北京时间自然日重置。` : '额度暂不可用，以提交结果为准。' }}</text>
        <view v-if="conditionsExpanded" class="mt-3">
          <view>
            <text class="mb-1 block text-[25rpx]">场合 *</text>
            <TaxonomySingleSelect v-model="draft.occasionId" :options="taxonomyState.data?.occasions ?? []" :disabled="busy || saving" />
          </view>
          <text v-if="taxonomyState.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
          <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
            <text class="text-[22rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
            <wd-button size="small" plain @click="taxonomy.load(true)">
              重试
            </wd-button>
          </view>
          <view class="mt-4">
            <text class="mb-1 block text-[25rpx]">方案类型 *</text>
            <wd-radio-group v-model="draft.planGender" :disabled="busy || saving" direction="horizontal" @change="choosePlanGender">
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
            <TaxonomyMultiSelect v-model="draft.seasonIds" :options="taxonomyState.data?.seasons ?? []" :disabled="busy || saving" show-empty empty-label="不限" />
          </view>
          <view class="mt-3">
            <text class="mb-1 block text-[25rpx]">排除颜色</text>
            <TaxonomyMultiSelect v-model="draft.excludedColorIds" :options="taxonomyState.data?.colors ?? []" :disabled="busy || saving" show-empty empty-label="不排除" />
          </view>
        </view>
      </view>

      <text v-if="error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ error }}</text>

      <wd-button
        class="mt-4 w-full"
        type="primary"
        :disabled="busy || saving || local.createUncertain || taskPending()"
        :loading="busy"
        @click="submit"
      >
        一键智能穿搭
      </wd-button>

      <view v-if="local.createUncertain" class="mt-3 rounded-[18rpx] bg-white p-4">
        <text class="block text-[24rpx] text-[#b54747]">网络状态不确定，本次任务可能已创建。请先检查“我的搭配”，避免重复生成。</text>
        <wd-button class="mt-3" size="small" variant="plain" @click="recoverCreate">
          已检查方案列表，{{ task?.result ? '重新保存' : '重新生成' }}
        </wd-button>
      </view>

      <view v-if="local.taskId && !task?.result && (restoring || taskPending())" class="mt-4 flex justify-center rounded-[18rpx] bg-white p-6">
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
        <wd-button v-if="error && local.outfitId && !local.createUncertain" class="mt-3" size="small" variant="plain" :disabled="saving" @click="retrySave">
          重试自动保存
        </wd-button>
      </view>
    </template>
  </view>
</template>
