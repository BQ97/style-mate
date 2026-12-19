import type { TaxonomySnapshot } from './taxonomy'
import { httpGet, httpPost } from '@/http/http'

export type RenderStatus = 'pending' | 'processing' | 'succeeded' | 'failed'

export interface SavedOutfit {
  id: number
  status: 'saved'
  title: string | null
  summary: string | null
  description: string | null
  conditions: Record<string, unknown> | null
  plan_gender: 'male' | 'female' | null
  mannequin_image_ref: string | null
  favorited: boolean
  store_id: number | null
  service_id: number | null
}

export interface SavedSnapshot extends TaxonomySnapshot {
  id: number
  image_ref: string | null
  source: string | null
  gender: 'male' | 'female' | 'unisex' | null
  top_role: 'base' | 'inner' | 'outer' | 'both' | null
}

export interface SavedDetail {
  outfit: SavedOutfit
  items: { garment_id: number | null, position: number, item_snapshot: SavedSnapshot }[]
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

function isRelativeImagePath(value: unknown): value is string {
  return typeof value === 'string'
    && value.length > 0
    && value.split('/').every(segment => segment !== '.' && segment !== '..' && /^[\w.-]+$/.test(segment))
}

function record(value: unknown): value is Record<string, any> {
  return !!value && typeof value === 'object' && !Array.isArray(value)
}

function id(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

function nullableId(value: unknown): value is number | null {
  return value === null || value === undefined || id(value)
}

function nullableString(value: unknown): value is string | null {
  return value === null || value === undefined || typeof value === 'string'
}

function stringArray(value: unknown): value is string[] {
  return Array.isArray(value) && value.every(item => typeof item === 'string')
}

function idArray(value: unknown): value is number[] {
  return Array.isArray(value) && value.every(item => id(item))
}

function status(value: unknown): value is RenderStatus {
  return value === 'pending' || value === 'processing' || value === 'succeeded' || value === 'failed'
}

function parseOutfit(value: unknown): SavedOutfit {
  if (!record(value) || !id(value.id) || value.status !== 'saved'
    || !nullableString(value.title) || !nullableString(value.summary) || !nullableString(value.description)
    || !(value.conditions === null || value.conditions === undefined || record(value.conditions) || (Array.isArray(value.conditions) && !value.conditions.length))
    || !(value.mannequin_image_ref === null || value.mannequin_image_ref === undefined || isRelativeImagePath(value.mannequin_image_ref))
    || !(value.plan_gender === null || value.plan_gender === undefined || value.plan_gender === 'male' || value.plan_gender === 'female')
    || !(value.favorited === undefined || typeof value.favorited === 'boolean')
    || !nullableId(value.store_id) || !nullableId(value.service_id)) {
    throw new Error('方案数据格式无效')
  }
  return {
    id: value.id,
    status: 'saved',
    title: value.title ?? null,
    summary: value.summary ?? null,
    description: value.description ?? null,
    conditions: record(value.conditions) ? value.conditions : null,
    plan_gender: (value.plan_gender ?? null) as 'male' | 'female' | null,
    mannequin_image_ref: value.mannequin_image_ref ?? null,
    favorited: value.favorited === true,
    store_id: value.store_id ?? null,
    service_id: value.service_id ?? null,
  }
}

function parseSnapshot(value: unknown): SavedSnapshot {
  if (!record(value) || !id(value.id)
    || !(value.image_ref === null || value.image_ref === undefined || isRelativeImagePath(value.image_ref))
    || (value.gender !== null && value.gender !== undefined && !['male', 'female', 'unisex'].includes(String(value.gender)))
    || (value.top_role !== null && value.top_role !== undefined && !['base', 'inner', 'outer', 'both'].includes(String(value.top_role)))
    || (value.source !== null && value.source !== undefined && typeof value.source !== 'string')) {
    throw new Error('方案快照格式无效')
  }
  const snapshot: TaxonomySnapshot = {
    category: nullableString(value.category) ? value.category ?? null : null,
    category_id: nullableId(value.category_id) ? value.category_id ?? null : null,
    category_label: nullableString(value.category_label) ? value.category_label ?? null : null,
    subcategory: nullableString(value.subcategory) ? value.subcategory ?? null : null,
    subcategory_id: nullableId(value.subcategory_id) ? value.subcategory_id ?? null : null,
    subcategory_label: nullableString(value.subcategory_label) ? value.subcategory_label ?? null : null,
    color: nullableString(value.color) ? value.color ?? null : null,
    color_id: nullableId(value.color_id) ? value.color_id ?? null : null,
    color_label: nullableString(value.color_label) ? value.color_label ?? null : null,
    secondary_color: nullableString(value.secondary_color) ? value.secondary_color ?? null : null,
    secondary_color_id: nullableId(value.secondary_color_id) ? value.secondary_color_id ?? null : null,
    secondary_color_label: nullableString(value.secondary_color_label) ? value.secondary_color_label ?? null : null,
    pattern: nullableString(value.pattern) ? value.pattern ?? null : null,
    pattern_id: nullableId(value.pattern_id) ? value.pattern_id ?? null : null,
    pattern_label: nullableString(value.pattern_label) ? value.pattern_label ?? null : null,
    seasons: stringArray(value.seasons) ? value.seasons : [],
    season_ids: idArray(value.season_ids) ? value.season_ids : [],
    season_labels: stringArray(value.season_labels) ? value.season_labels : [],
    occasions: stringArray(value.occasions) ? value.occasions : [],
    occasion_ids: idArray(value.occasion_ids) ? value.occasion_ids : [],
    occasion_labels: stringArray(value.occasion_labels) ? value.occasion_labels : [],
  }
  return {
    ...snapshot,
    id: value.id,
    image_ref: value.image_ref ?? null,
    source: typeof value.source === 'string' ? value.source : null,
    gender: (value.gender ?? null) as SavedSnapshot['gender'],
    top_role: (value.top_role ?? null) as SavedSnapshot['top_role'],
  }
}

export async function savedOutfits(page: number) {
  if (!id(page))
    throw new Error('页码无效')
  const value = await httpGet<unknown>('/employee/outfits', { current_page: page, per_page: 20, status: 'saved' }, undefined, options)
  if (!record(value) || !Array.isArray(value.data) || value.current_page !== page || !id(value.last_page))
    throw new Error('方案列表格式无效')
  const saved = value.data.filter((item: unknown) => record(item) && item.status === 'saved')
  return { data: saved.map(parseOutfit), lastPage: value.last_page as number }
}

export async function savedOutfit(outfitId: number): Promise<SavedDetail> {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const value = await httpGet<unknown>(`/employee/outfits/${outfitId}`, undefined, undefined, options)
  if (!record(value) || !Array.isArray(value.items))
    throw new Error('方案详情格式无效')
  const outfit = parseOutfit(value.outfit)
  if (outfit.id !== outfitId)
    throw new Error('方案编号不匹配')
  const items = value.items.map((item: unknown) => {
    if (!record(item) || !nullableId(item.garment_id) || !Number.isSafeInteger(item.position) || item.position < 0)
      throw new Error('方案快照格式无效')
    return {
      garment_id: item.garment_id ?? null,
      position: item.position as number,
      item_snapshot: parseSnapshot(item.item_snapshot),
    }
  })
  return { outfit, items: items.sort((a, b) => a.position - b.position) }
}

export async function createMannequinRender(outfitId: number) {
  if (!id(outfitId))
    throw new Error('方案编号无效')
  const value = await httpPost<unknown>(`/employee/outfits/${outfitId}/mannequin-renders`, {}, undefined, undefined, options)
  if (!record(value) || !id(value.task_id) || !status(value.status) || value.is_simulated !== false)
    throw new Error('任务提交结果无法确认，请检查后再试')
  return value.task_id as number
}

export async function mannequinRender(taskId: number, outfitId: number): Promise<RenderTask> {
  if (!id(taskId) || !id(outfitId))
    throw new Error('任务编号无效')
  const value = await httpGet<unknown>(`/employee/outfit-renders/${taskId}`, undefined, undefined, options)
  if (!record(value) || value.task_id !== taskId || value.outfit_id !== outfitId || !status(value.status) || value.is_simulated !== false
    || !nullableString(value.error_code) || !nullableString(value.error_message)
    || (value.status === 'succeeded' ? !record(value.result) || !isRelativeImagePath(value.result.image_ref) : value.result !== null)) {
    throw new Error('展示图任务格式无效')
  }
  return {
    task_id: taskId,
    outfit_id: outfitId,
    status: value.status,
    error_code: value.error_code ?? null,
    error_message: value.error_message ?? null,
    image_ref: value.status === 'succeeded' ? value.result.image_ref as string : null,
  }
}
