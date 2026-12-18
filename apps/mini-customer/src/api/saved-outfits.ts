import type { TaxonomySnapshot } from './taxonomy'
import { httpDelete, httpGet, httpPost } from '@/http/http'
import { isPublicImagePath } from './customer-image'
import { parseTaxonomySnapshot } from './taxonomy'

export type RenderStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export interface SavedOutfit {
  id: number
  status: 'saved'
  title: string | null
  description: string | null
  conditions: Record<string, unknown> | null
  plan_gender: 'male' | 'female' | null
  mannequin_image_ref: string | null
  favorited: boolean
  store_id: number | null
  service_id: number | null
}
export interface SavedDetail {
  outfit: SavedOutfit
  items: { garment_id: number | null, position: number, item_snapshot: SavedSnapshot }[]
}
export interface SavedSnapshot extends TaxonomySnapshot {
  id: number
  image_ref: string | null
  source: string | null
  gender: 'male' | 'female' | 'unisex' | null
  top_role: 'base' | 'inner' | 'outer' | 'both' | null
}
export interface RenderTask {
  task_id: number
  outfit_id: number
  status: RenderStatus
  error_message: string | null
  error_code: string | null
  image_ref: string | null
}

const options = { hideErrorToast: true }
function record(v: unknown): v is Record<string, any> {
  return !!v && typeof v === 'object' && !Array.isArray(v)
}
function id(v: unknown): v is number {
  return typeof v === 'number' && Number.isSafeInteger(v) && v > 0
}
function nullableString(v: unknown): v is string | null {
  return v === null || typeof v === 'string'
}
function status(v: unknown): v is RenderStatus {
  return v === 'pending' || v === 'processing' || v === 'succeeded' || v === 'failed'
}
function parseOutfit(v: unknown): SavedOutfit {
  if (!record(v) || !id(v.id) || v.status !== 'saved' || !nullableString(v.title) || !nullableString(v.description)
    || !(v.conditions === null || record(v.conditions) || (Array.isArray(v.conditions) && !v.conditions.length))
    || !(v.mannequin_image_ref === null || isPublicImagePath(v.mannequin_image_ref))
    || !(v.plan_gender === null || v.plan_gender === undefined || v.plan_gender === 'male' || v.plan_gender === 'female')
    || typeof v.favorited !== 'boolean' || !(v.store_id === null || id(v.store_id)) || !(v.service_id === null || id(v.service_id))) {
    throw new Error('方案数据格式无效')
  }
  return { id: v.id, status: 'saved', title: v.title, description: v.description, conditions: record(v.conditions) ? v.conditions : null, plan_gender: (v.plan_gender ?? null) as 'male' | 'female' | null, mannequin_image_ref: v.mannequin_image_ref, favorited: v.favorited, store_id: v.store_id, service_id: v.service_id }
}
export async function savedOutfits(page: number, favorites: boolean) {
  if (!id(page))
    throw new Error('页码无效')
  const v = await httpGet<unknown>('/customer/outfits', { current_page: page, per_page: 20, status: 'saved', ...(favorites ? { favorited: true } : {}) }, undefined, options)
  if (!record(v) || !Array.isArray(v.data) || v.current_page !== page || v.per_page !== 20 || !id(v.last_page))
    throw new Error('方案列表格式无效')
  return { data: v.data.map(parseOutfit), lastPage: v.last_page as number }
}
export async function savedOutfit(outfitId: number): Promise<SavedDetail> {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const v = await httpGet<unknown>(`/customer/outfits/${outfitId}`, undefined, undefined, options)
  if (!record(v) || !Array.isArray(v.items))
    throw new Error('方案详情格式无效')
  const outfit = parseOutfit(v.outfit)
  if (outfit.id !== outfitId)
    throw new Error('方案编号不匹配')
  const items = v.items.map((item: unknown) => {
    if (!record(item) || !(item.garment_id === null || id(item.garment_id)) || !Number.isSafeInteger(item.position) || item.position < 0
      || !record(item.item_snapshot) || !id(item.item_snapshot.id)
      || !(item.item_snapshot.image_ref === null || isPublicImagePath(item.item_snapshot.image_ref))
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
    return { garment_id: item.garment_id as number | null, position: item.position as number, item_snapshot: { ...snapshot, id: item.item_snapshot.id, image_ref: item.item_snapshot.image_ref, source: typeof item.item_snapshot.source === 'string' ? item.item_snapshot.source : null, gender: (item.item_snapshot.gender ?? null) as 'male' | 'female' | 'unisex' | null, top_role: (item.item_snapshot.top_role ?? null) as 'base' | 'inner' | 'outer' | 'both' | null } }
  })
  return { outfit, items: items.sort((a, b) => a.position - b.position) }
}
export async function setSavedFavorite(outfitId: number, favorite: boolean) {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const path = `/customer/outfits/${outfitId}/favorites`
  const v = favorite ? await httpPost<unknown>(path, {}, undefined, undefined, options) : await httpDelete<unknown>(path, undefined, undefined, options)
  if (!record(v) || v.outfit_id !== outfitId || v.favorited !== favorite || (favorite ? typeof v.favorited_at !== 'string' : v.favorited_at !== null))
    throw new Error('收藏结果无法确认，请刷新')
}
export async function deleteSavedOutfit(outfitId: number) {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const v = await httpDelete<unknown>(`/customer/outfits/${outfitId}`, undefined, undefined, options)
  if (!record(v) || v.outfit_id !== outfitId || v.deleted !== true)
    throw new Error('删除结果无法确认，请刷新')
}
export async function createMannequinRender(outfitId: number) {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const v = await httpPost<unknown>(`/customer/outfits/${outfitId}/mannequin-renders`, {}, undefined, undefined, options)
  if (!record(v) || !id(v.task_id) || !status(v.status) || v.is_simulated !== false)
    throw new Error('任务提交结果无法确认，请检查后再试')
  return v.task_id
}
export async function mannequinRender(taskId: number, outfitId: number): Promise<RenderTask> {
  if (!id(taskId) || !id(outfitId))
    throw new Error('任务编号无效')
  const v = await httpGet<unknown>(`/customer/outfit-renders/${taskId}`, undefined, undefined, options)
  if (!record(v) || v.task_id !== taskId || v.outfit_id !== outfitId || !status(v.status) || v.is_simulated !== false
    || !nullableString(v.error_code) || !nullableString(v.error_message)
    || (v.status === 'succeeded' ? !record(v.result) || !isPublicImagePath(v.result.image_ref) : v.result !== null)) {
    throw new Error('展示图任务格式无效')
  }
  return {
    task_id: taskId,
    outfit_id: outfitId,
    status: v.status,
    error_code: v.error_code,
    error_message: v.error_message,
    image_ref: v.status === 'succeeded' ? v.result.image_ref : null,
  }
}
