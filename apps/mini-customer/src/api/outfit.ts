import type { TaxonomySnapshot } from './taxonomy'
import { httpGet, httpPost } from '@/http/http'
import type { OutfitSource } from '@/pages/outfit/draft'
import { parseTaxonomySnapshot } from './taxonomy'

export interface PlanInput {
  source: OutfitSource
  occasion_id: number
  plan_gender: 'male' | 'female'
  style?: string
  budget_max?: number
  season_ids?: number[]
  excluded_color_ids?: number[]
  garment_ids?: number[]
}
export interface PlanItem { garment_id: number, position: number, reason: string }
export interface PlanTask {
  task_id: number
  status: 'pending' | 'processing' | 'succeeded' | 'failed'
  result: { items: PlanItem[], description: string, plan_gender: 'male' | 'female' } | null
  error_code: string | null
  error_message: string | null
}
export interface DailyUsage { limit: number, used: number, remaining: number, resets_at: string }
export interface Snapshot extends TaxonomySnapshot {
  id: number
  image_ref: string | null
  gender: 'male' | 'female' | 'unisex' | null
  top_role: 'base' | 'inner' | 'outer' | 'both' | null
}
export interface OutfitDetail {
  outfit: { id: number, status: 'draft' | 'saved', title: string | null, description: string | null, conditions: Record<string, unknown> | null, plan_gender: 'male' | 'female' | null }
  items: { garment_id: number | null, position: number, item_snapshot: Snapshot }[]
}
function record(v: unknown): v is Record<string, unknown> {
  return !!v && typeof v === 'object' && !Array.isArray(v)
}
function id(v: unknown): v is number {
  return typeof v === 'number' && Number.isSafeInteger(v) && v > 0
}
function nullableId(v: unknown): v is number | null {
  return v === null || id(v)
}
function nonnegativeInteger(v: unknown): v is number {
  return typeof v === 'number' && Number.isSafeInteger(v) && v >= 0
}
function nullable(v: unknown): v is string | null {
  return v === null || typeof v === 'string'
}
function status(v: unknown): v is PlanTask['status'] {
  return v === 'pending' || v === 'processing' || v === 'succeeded' || v === 'failed'
}
function planItems(v: unknown): v is PlanItem[] {
  return Array.isArray(v) && v.length > 0 && v.length <= 4 && v.every(i => record(i) && id(i.garment_id) && id(i.position) && i.position <= 4 && typeof i.reason === 'string' && !!i.reason.trim())
    && new Set(v.map(i => i.garment_id)).size === v.length && new Set(v.map(i => i.position)).size === v.length
}
export function parseTask(v: unknown): PlanTask {
  if (!record(v) || !id(v.task_id) || !status(v.status) || v.is_simulated !== false || !nullable(v.error_code) || !nullable(v.error_message))
    throw new Error('任务数据格式无效')
  if (v.status === 'succeeded') {
    if (!record(v.result) || typeof v.result.description !== 'string' || (v.result.plan_gender !== 'male' && v.result.plan_gender !== 'female') || !planItems(v.result.items))
      throw new Error('搭配结果格式无效')
    return { task_id: v.task_id, status: v.status, result: { description: v.result.description, plan_gender: v.result.plan_gender, items: [...v.result.items].sort((a, b) => a.position - b.position) }, error_code: v.error_code, error_message: v.error_message }
  }
  if (v.result !== null)
    throw new Error('任务数据格式无效')
  return { task_id: v.task_id, status: v.status, result: null, error_code: v.error_code, error_message: v.error_message }
}
export async function createPlan(input: PlanInput) {
  const v = await httpPost<unknown>('/api/customer/outfit-generations', input, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || !id(v.task_id) || !status(v.status) || v.is_simulated !== false)
    throw new Error('任务提交结果无法确认，请检查后再试')
  return v.task_id
}
export async function getPlan(taskId: number) {
  const task = parseTask(await httpGet<unknown>(`/api/customer/outfit-generations/${taskId}`, undefined, undefined, { hideErrorToast: true }))
  if (task.task_id !== taskId)
    throw new Error('任务编号不匹配')
  return task
}
export async function getDailyUsage(): Promise<DailyUsage> {
  const v = await httpGet<unknown>('/api/customer/system/daily-usage', undefined, undefined, { hideErrorToast: true })
  if (!record(v) || !nonnegativeInteger(v.limit) || !nonnegativeInteger(v.used) || !nonnegativeInteger(v.remaining) || typeof v.resets_at !== 'string' || !Number.isFinite(Date.parse(v.resets_at)))
    throw new Error('每日额度数据格式无效')
  return { ...v, limit: v.limit, used: v.used, remaining: v.remaining, resets_at: v.resets_at }
}
function parseOutfit(v: unknown): OutfitDetail['outfit'] {
  if (!record(v) || !id(v.id) || (v.status !== 'draft' && v.status !== 'saved') || !nullable(v.title) || !nullable(v.description) || !(v.plan_gender === null || v.plan_gender === 'male' || v.plan_gender === 'female') || !(v.conditions === null || record(v.conditions) || (Array.isArray(v.conditions) && v.conditions.length === 0)))
    throw new Error('方案数据格式无效')
  return { id: v.id, status: v.status, title: v.title, description: v.description, conditions: record(v.conditions) ? v.conditions : null, plan_gender: v.plan_gender as 'male' | 'female' | null }
}
function parseDetail(v: unknown): OutfitDetail {
  if (!record(v) || !Array.isArray(v.items))
    throw new Error('方案数据格式无效')
  const outfit = parseOutfit(v.outfit)
  const items = v.items.map((item: unknown) => {
    if (!record(item) || !nullableId(item.garment_id) || !nonnegativeInteger(item.position) || !record(item.item_snapshot) || !id(item.item_snapshot.id) || !nullable(item.item_snapshot.image_ref)
      || !(item.item_snapshot.gender === null || item.item_snapshot.gender === undefined || ['male', 'female', 'unisex'].includes(item.item_snapshot.gender as string))
      || !(item.item_snapshot.top_role === null || item.item_snapshot.top_role === undefined || ['base', 'inner', 'outer', 'both'].includes(item.item_snapshot.top_role as string))) {
      throw new Error('方案快照格式无效')
    }
    let snapshot: TaxonomySnapshot
    try {
      snapshot = parseTaxonomySnapshot(item.item_snapshot, { requireCategory: true })
    }
    catch {
      throw new Error('方案快照格式无效')
    }
    return {
      garment_id: item.garment_id,
      position: item.position,
      item_snapshot: {
        ...snapshot,
        id: item.item_snapshot.id,
        image_ref: item.item_snapshot.image_ref,
        gender: (item.item_snapshot.gender ?? null) as 'male' | 'female' | 'unisex' | null,
        top_role: (item.item_snapshot.top_role ?? null) as 'base' | 'inner' | 'outer' | 'both' | null,
      },
    }
  })
  return { outfit, items: items.sort((a, b) => a.position - b.position) }
}
export async function createOutfit(result: NonNullable<PlanTask['result']>) {
  return parseDetail(await httpPost<unknown>('/api/customer/outfits', {
    description: result.description,
    plan_gender: result.plan_gender,
    conditions: { generated_reasons: result.items.map(({ garment_id, reason }) => ({ garment_id, reason })) },
    items: result.items.map(({ garment_id, position }) => ({ garment_id, position })),
  }, undefined, undefined, { hideErrorToast: true }))
}
export async function saveOutfit(outfitId: number) {
  const v = await httpPost<unknown>(`/api/customer/outfits/${outfitId}/save`, {}, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || v.outfit_id !== outfitId || v.status !== 'saved')
    throw new Error('保存结果无法确认，请重试')
}
export async function getOutfit(outfitId: number) {
  const detail = parseDetail(await httpGet<unknown>(`/api/customer/outfits/${outfitId}`, undefined, undefined, { hideErrorToast: true }))
  if (detail.outfit.id !== outfitId)
    throw new Error('方案编号不匹配')
  return detail
}
export async function listOutfits(page: number, filter: 'saved' | 'draft') {
  const v = await httpGet<unknown>('/api/customer/outfits', { current_page: page, per_page: 20, status: filter }, undefined, { hideErrorToast: true })
  if (!record(v) || !Array.isArray(v.data) || v.current_page !== page || v.per_page !== 20 || !id(v.last_page))
    throw new Error('方案列表格式无效')
  return { data: v.data.map(parseOutfit), lastPage: v.last_page }
}
