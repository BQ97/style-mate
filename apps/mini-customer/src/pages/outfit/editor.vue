<script setup lang="ts">
import type { OutfitSource, PlanGender, SelectedPiece } from './draft'
import type { PlanTask } from '@/api/outfit'
import { createOutfit, createPlan, getDailyUsage, getPlan, saveOutfit } from '@/api/outfit'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import { useOutfitTaskStore } from '@/store/outfit-task'
import GarmentImage from '@/pages/wardrobe/components/GarmentImage.vue'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import TaxonomySingleSelect from '@/components/taxonomy-select/TaxonomySingleSelect.vue'
import { clearOutfitDraft, outfitDraft, planGenderLabels, selectionComposition, setPlanGender, setSource, toggleSelection, validateSelection } from './draft'
import { outfitError } from './errors'
import { planInput, resolvePlanItems } from './plan'

definePage({ style: { navigationBarTitleText: 'AI 搭配', navigationBarBackgroundColor: '#f1f1f1' } })

const token = useTokenStore()
const user = useUserStore()
const local = useOutfitTaskStore()
const session = () => token.hasLogin ? token.validToken : ''
const draft = outfitDraft(session(), session)
const taxonomy = useTaxonomy(session)
const taxonomyState = taxonomy.state
const busy = ref(false)
const error = ref('')
const usage = ref<Awaited<ReturnType<typeof getDailyUsage>> | null>(null)
const task = ref<PlanTask | null>(null)
const pieces = ref<SelectedPiece[]>([])
const composition = ref<{ complete: boolean, message: string } | null>(null)
const isTryOn = ref(false)
const visible = ref(false)
let revision = 0
let timer: ReturnType<typeof setTimeout> | undefined
let polling = false
const sources: { value: OutfitSource, label: string }[] = [
  { value: 'personal_wardrobe', label: '个人衣橱' },
  { value: 'store_products', label: '获准门店商品' },
  { value: 'mixed', label: '混合' },
]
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
  composition.value = null
  usage.value = null
  error.value = ''
  busy.value = false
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
async function poll() {
  if (!visible.value || !local.taskId || !session() || polling)
    return
  if (timer)
    clearTimeout(timer)
  timer = undefined
  polling = true
  const current = revision
  const start = session()
  const id = local.taskId
  try {
    const result = await getPlan(id)
    if (current !== revision || session() !== start || local.taskId !== id)
      return
    task.value = result
    pieces.value = []
    composition.value = null
    error.value = ''
    if (result.status === 'succeeded' && result.result) {
      const resolved = await resolvePlanItems(result.result.items)
      if (current !== revision || session() !== start || local.taskId !== id)
        return
      pieces.value = resolved
      composition.value = selectionComposition(resolved, result.result.plan_gender)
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
  catch (e) { error.value = outfitError(e, '读取账户失败，请重试') }
})
onHide(() => {
  visible.value = false
  invalidate()
})
onUnload(() => {
  visible.value = false
  invalidate()
})
function discard() {
  uni.showModal({ title: '丢弃草稿', content: '清空本次条件和选品？不会修改长期偏好。', success: (result) => {
    if (result.confirm)
      clearOutfitDraft()
  } })
}
function choosePlanGender(value: PlanGender) {
  const removed = setPlanGender(value)
  if (removed)
    uni.showToast({ title: `已移除 ${removed} 件不适用当前方案的衣物`, icon: 'none' })
}
async function submit() {
  if (busy.value)
    return
  busy.value = true
  const start = session()
  const current = revision
  let posting = false
  error.value = ''
  try {
    if (!await identity() || !start || session() !== start)
      return
    const before = JSON.stringify(planInput(draft))
    const removed = await validateSelection(draft, start, session)
    if (current !== revision || session() !== start)
      return
    if (removed)
      throw new Error(`已移除 ${removed} 件已删除、无权使用或与方案类型不匹配的衣物，请重新选择。`)
    const input = planInput(draft)
    if (JSON.stringify(input) !== before)
      throw new Error('条件或选品已变化，请重新提交。')
    posting = true
    const id = await createPlan(input)
    if (session() !== start)
      return
    local.setTaskId(id)
    local.setOutfitId(0)
    local.setCreateUncertain(false)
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
    if (code?.code === 429 || code?.statusCode === 429)
      void refreshUsage(start)
    error.value = outfitError(e, '提交失败，请检查网络后重试')
    if (posting && (code?.code === 422 || code?.statusCode === 422))
      error.value += ' 请检查条件及选品。'
    else if (posting && ![401, 403, 429].includes(code?.code || code?.statusCode || 0))
      error.value += ' 网络中断时任务可能已创建，本机未收到编号则无法找回，请谨慎重试。'
  }
  finally {
    if (session() === start)
      busy.value = false
  }
}
async function save() {
  if (busy.value || local.createUncertain || !task.value?.result || pieces.value.length !== task.value.result.items.length || !composition.value?.complete)
    return
  busy.value = true
  const start = session()
  const current = revision
  error.value = ''
  try {
    if (!await identity() || !start || session() !== start || !task.value?.result)
      return
    if (!local.outfitId) {
      const resolved = await resolvePlanItems(task.value.result.items)
      if (current !== revision || session() !== start)
        return
      const latestComposition = selectionComposition(resolved, task.value.result.plan_gender)
      composition.value = latestComposition
      pieces.value = resolved
      if (!latestComposition.complete)
        throw new Error(`当前搭配不完整，不能保存：${latestComposition.message}`)
      let result: Awaited<ReturnType<typeof createOutfit>>
      try {
        result = await createOutfit(task.value.result)
      }
      catch (e) {
        const code = e as { code?: number, statusCode?: number }
        if (session() === start && ![401, 403, 404, 422, 429].includes(code?.code || code?.statusCode || 0))
          local.setCreateUncertain(true)
        throw e
      }
      if (session() !== start)
        return
      local.setOutfitId(result.outfit.id)
    }
    await saveOutfit(local.outfitId)
    if (current !== revision || session() !== start)
      return
    uni.showToast({ title: '保存成功', icon: 'success' })
  }
  catch (e) {
    if (current === revision && session() === start)
      error.value = `${outfitError(e, '保存失败')}。若创建草稿时网络中断，请先到我的搭配检查草稿，避免重复创建。`
  }
  finally {
    if (session() === start)
      busy.value = false
  }
}
function openSelection() {
  uni.navigateTo({ url: '/pages/outfit/select' })
}
function openOutfits() {
  uni.navigateTo({ url: '/pages/outfit/index' })
}
function forgetTask() {
  uni.showModal({ title: '移除本机记录', content: '只移除本机任务编号，服务端任务不会删除；移除后不能通过本机恢复该任务。', success: (result) => {
    if (!result.confirm)
      return
    invalidate()
    local.setTaskId(0)
    local.setOutfitId(0)
    local.setCreateUncertain(false)
    task.value = null
    pieces.value = []
    composition.value = null
    error.value = ''
  } })
}
function retryCreate() {
  uni.showModal({ title: '确认重新创建', content: '请先在“我的搭配”检查草稿。若之前已创建，重新创建会产生重复草稿。', success: (result) => {
    if (result.confirm)
      local.setCreateUncertain(false)
  } })
}
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4 pb-20 text-[#252b25]">
    <view v-if="isTryOn" class="rounded-[18rpx] bg-white p-4">
      虚拟试穿暂未接入。
    </view>
    <template v-else>
      <view class="rounded-[18rpx] bg-white p-4">
        <text class="block text-[34rpx] font-semibold">本次搭配条件</text>
        <text class="mt-2 block text-[23rpx] text-[#68756a]">搭配与试穿共享每日免费次数，失败不计。{{ usage ? `今日剩余 ${usage.remaining}/${usage.limit} 次，按北京时间自然日重置。` : '额度暂不可用，以提交结果为准。' }}</text>
        <text class="mt-2 block text-[23rpx] text-[#68756a]">草稿仅本次应用运行期间保留，不修改长期偏好。场合必填；季节和排除颜色请从当前发布规则选择。</text>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">场合 *</text>
          <TaxonomySingleSelect v-model="draft.occasionId" :options="taxonomyState.data?.occasions ?? []" :disabled="busy" />
        </view>
        <text v-if="taxonomyState.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
        <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
          <text class="text-[22rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
          <wd-button size="small" plain @click="taxonomy.load(true)">
            重试
          </wd-button>
        </view>
        <text class="mt-4 block text-[26rpx]">本次方案类型（默认账号性别，可随时改选）</text>
        <view class="mt-3 flex flex-wrap gap-2">
          <wd-button v-for="(label, value) in planGenderLabels" :key="value" size="small" :disabled="busy" :type="draft.planGender === value ? 'primary' : 'default'" :variant="draft.planGender === value ? 'base' : 'plain'" @click="choosePlanGender(value)">
            {{ label }}方案
          </wd-button>
        </view>
        <text v-if="!draft.planGender" class="mt-2 block text-[23rpx] text-[#b54747]">请选择男装或女装方案。</text>
        <wd-input v-model="draft.style" label="风格" placeholder="选填" clearable />
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">季节</text>
          <TaxonomyMultiSelect v-model="draft.seasonIds" :options="taxonomyState.data?.seasons ?? []" :disabled="busy" show-empty empty-label="不限" />
        </view>
        <wd-input v-model="draft.budget" label="预算上限" placeholder="选填" clearable />
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">排除颜色</text>
          <TaxonomyMultiSelect v-model="draft.excludedColorIds" :options="taxonomyState.data?.colors ?? []" :disabled="busy" show-empty empty-label="不排除" />
        </view>
        <text class="mt-4 block text-[26rpx]">衣物来源（切换会移除不适用选品）</text>
        <view class="mt-3 flex flex-wrap gap-2">
          <wd-button v-for="source in sources" :key="source.value" size="small" :disabled="busy" :type="draft.source === source.value ? 'primary' : 'default'" :variant="draft.source === source.value ? 'base' : 'plain'" @click="setSource(source.value)">
            {{ source.label }}
          </wd-button>
        </view>
      </view>
      <view class="mt-4 rounded-[18rpx] bg-white p-4">
        <text class="block text-[27rpx] font-semibold">已选 {{ draft.selected.length }} 件</text>
        <text class="mt-2 block text-[23rpx] text-[#68756a]">不指定衣物时由服务端从所选来源挑选。无图衣物可用于文字方案，但后续展示图需补图。</text>
        <view v-for="item in draft.selected" :key="item.id" class="flex items-center justify-between border-b border-[#f0f1ec] py-3">
          <text>{{ item.kind === 'personal' ? '个人' : '门店商品' }} · {{ item.category_label }} · {{ item.color_label || '未填写颜色' }}</text><text @click="toggleSelection(item)">移除</text>
        </view>
        <wd-button class="mt-3" variant="plain" :disabled="busy" @click="openSelection">
          选择衣物
        </wd-button>
      </view>
      <text v-if="error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ error }}</text>
      <wd-button class="mt-4 w-full" type="primary" :disabled="busy || (!!local.taskId && (!task || task.status === 'pending' || task.status === 'processing'))" :loading="busy" @click="submit">
        生成文字方案
      </wd-button>
      <wd-button class="mt-3 w-full" variant="plain" :disabled="busy" @click="discard">
        丢弃条件草稿
      </wd-button>
      <view v-if="local.taskId" class="mt-4 rounded-[18rpx] bg-white p-4">
        <text class="block font-semibold">任务状态：{{ task?.status === 'pending' ? '排队中' : task?.status === 'processing' ? '生成中' : task?.status === 'succeeded' ? '已完成' : task?.status === 'failed' ? '失败' : '待查询' }}</text>
        <text class="mt-2 block text-[23rpx] text-[#68756a]">仅可在本机恢复保留的任务，不支持跨设备找回全部任务。</text>
        <text v-if="task?.status === 'failed'" class="mt-2 block">{{ task.error_message || '生成失败，请重试或修改条件。' }}</text>
        <template v-if="task?.result && pieces.length === task.result.items.length">
          <text class="mt-3 block text-[23rpx] text-[#68756a]">本次方案类型：{{ planGenderLabels[task.result.plan_gender] }}</text>
          <text class="mt-3 block">{{ task.result.description }}</text>
          <text v-if="composition && !composition.complete" class="mt-3 block text-[23rpx] text-[#b54747]">{{ composition.message }} 当前组合不能保存，请返回调整条件或选品。</text>
          <view v-for="(item, index) in task.result.items" :key="item.garment_id" class="flex gap-3 border-b border-[#f0f1ec] py-3">
            <view class="h-[80rpx] w-[80rpx]">
              <GarmentImage :path="pieces[index].image_ref" />
            </view>
            <view class="flex-1">
              <text class="block">{{ item.position }} · {{ pieces[index].category_label }} · {{ pieces[index].color_label || '未填写颜色' }}</text><text class="block text-[23rpx]">{{ item.reason }}</text>
            </view>
          </view>
          <wd-button class="mt-3 w-full" :disabled="busy || local.createUncertain || !composition?.complete" :loading="busy" @click="save">
            确认并保存方案
          </wd-button>
          <wd-button v-if="local.createUncertain" class="mt-3" size="small" variant="plain" @click="retryCreate">
            已检查草稿，重新创建
          </wd-button>
        </template>
        <wd-button class="mt-3" size="small" variant="plain" @click="poll">
          刷新状态 / 重试查询
        </wd-button>
        <wd-button class="mt-3" size="small" variant="plain" @click="openOutfits">
          查看我的搭配
        </wd-button>
        <wd-button class="mt-3" size="small" variant="plain" @click="forgetTask">
          移除本机记录
        </wd-button>
      </view>
    </template>
  </view>
</template>
