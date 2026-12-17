import { httpDelete, httpGet, httpPatch, httpPost } from '@/http/http'

export type GarmentGender = 'male' | 'female' | 'unisex'
export type TopRole = 'base' | 'inner' | 'outer' | 'both'

export interface Garment {
  id: number
  customer_id: number
  store_id: null
  image_ref: string | null
  category_id: number
  category: string
  category_label: string
  subcategory_id: number | null
  subcategory: string | null
  subcategory_label: string | null
  color_id: number | null
  color: string | null
  color_label: string | null
  secondary_color_id: number | null
  secondary_color: string | null
  secondary_color_label: string | null
  pattern_id: number | null
  pattern: string | null
  pattern_label: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  season_ids: number[]
  seasons: string[]
  season_labels: string[]
  occasion_ids: number[]
  occasions: string[]
  occasion_labels: string[]
  source: 'manual' | 'recognition'
  notes: string | null
}

export interface WardrobeFilters {
  category_id?: number
  color_id?: number
  season_id?: number
  occasion_id?: number
  source?: 'manual' | 'recognition'
}

export interface WardrobePage {
  data: Garment[]
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface GarmentAttributes {
  image_ref: string | null
  category_id: number
  subcategory_id: number | null
  color_id: number | null
  secondary_color_id: number | null
  pattern_id: number | null
  gender: GarmentGender | null
  top_role: TopRole | null
  season_ids: number[]
  occasion_ids: number[]
  notes: string | null
}

function record(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}
function positiveInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}
function nonEmptyString(value: unknown): value is string {
  return typeof value === 'string' && value.trim() !== ''
}
function nullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string'
}
function taxonomyRef(id: unknown, code: unknown, label: unknown, required = false) {
  if (id === null) {
    if (required)
      return false
    return code === null && label === null
  }
  return positiveInteger(id) && nonEmptyString(code) && nonEmptyString(label)
}
function taxonomyList(ids: unknown, codes: unknown, labels: unknown): ids is number[] {
  return Array.isArray(ids) && Array.isArray(codes) && Array.isArray(labels)
    && ids.every(positiveInteger) && codes.every(nonEmptyString) && labels.every(nonEmptyString)
    && ids.length === codes.length && codes.length === labels.length
    && new Set(ids).size === ids.length
}
function nullableEnum<T extends string>(value: unknown, values: readonly T[]): value is T | null {
  return value === null || (typeof value === 'string' && values.includes(value as T))
}
export function parseGarment(value: unknown): Garment {
  if (!record(value) || !positiveInteger(value.id) || !positiveInteger(value.customer_id) || value.store_id !== null
    || !nullableString(value.image_ref)
    || !taxonomyRef(value.category_id, value.category, value.category_label, true)
    || !taxonomyRef(value.subcategory_id, value.subcategory, value.subcategory_label)
    || !taxonomyRef(value.color_id, value.color, value.color_label)
    || !taxonomyRef(value.secondary_color_id, value.secondary_color, value.secondary_color_label)
    || !taxonomyRef(value.pattern_id, value.pattern, value.pattern_label)
    || !nullableEnum(value.gender, ['male', 'female', 'unisex'] as const)
    || !nullableEnum(value.top_role, ['base', 'inner', 'outer', 'both'] as const)
    || !taxonomyList(value.season_ids, value.seasons, value.season_labels)
    || !taxonomyList(value.occasion_ids, value.occasions, value.occasion_labels)
    || (value.source !== 'manual' && value.source !== 'recognition') || !nullableString(value.notes)) {
    throw new Error('衣物数据格式无效')
  }
  return {
    id: value.id,
    customer_id: value.customer_id,
    store_id: null,
    image_ref: value.image_ref,
    category_id: value.category_id as number,
    category: value.category as string,
    category_label: value.category_label as string,
    subcategory_id: value.subcategory_id as number | null,
    subcategory: value.subcategory as string | null,
    subcategory_label: value.subcategory_label as string | null,
    color_id: value.color_id as number | null,
    color: value.color as string | null,
    color_label: value.color_label as string | null,
    secondary_color_id: value.secondary_color_id as number | null,
    secondary_color: value.secondary_color as string | null,
    secondary_color_label: value.secondary_color_label as string | null,
    pattern_id: value.pattern_id as number | null,
    pattern: value.pattern as string | null,
    pattern_label: value.pattern_label as string | null,
    gender: value.gender,
    top_role: value.top_role,
    season_ids: value.season_ids as number[],
    seasons: value.seasons as string[],
    season_labels: value.season_labels as string[],
    occasion_ids: value.occasion_ids as number[],
    occasions: value.occasions as string[],
    occasion_labels: value.occasion_labels as string[],
    source: value.source,
    notes: value.notes,
  }
}

export async function getWardrobePage(page: number, perPage: number, filters: WardrobeFilters): Promise<WardrobePage> {
  const value = await httpGet<unknown>('/api/customer/wardrobe/items', {
    current_page: page,
    per_page: perPage,
    ...filters,
  }, undefined, { hideErrorToast: true })
  if (!record(value) || !Array.isArray(value.data) || !positiveInteger(value.current_page)
    || !positiveInteger(value.last_page) || !positiveInteger(value.per_page)
    || typeof value.total !== 'number' || !Number.isSafeInteger(value.total) || value.total < 0
    || value.current_page !== page || value.per_page !== perPage) {
    throw new Error('衣橱分页数据格式无效')
  }
  return { data: value.data.map(parseGarment), current_page: value.current_page, last_page: value.last_page, per_page: value.per_page, total: value.total }
}

export async function getWardrobeGarment(id: number): Promise<Garment> {
  if (!positiveInteger(id))
    throw new Error('衣物编号无效')
  const value = await httpGet<unknown>(`/api/customer/wardrobe/items/${id}`, undefined, undefined, { hideErrorToast: true })
  if (!record(value))
    throw new Error('衣物数据格式无效')
  const garment = parseGarment(value.garment)
  if (garment.id !== id)
    throw new Error('衣物数据格式无效')
  return garment
}

export async function createWardrobeGarment(attributes: GarmentAttributes): Promise<void> {
  if (!nonEmptyString(attributes.image_ref))
    throw new Error('请先选择并上传衣物照片')
  const value = await httpPost<unknown>('/api/customer/wardrobe/items', { ...attributes, source: 'manual' }, undefined, undefined, { hideErrorToast: true })
  if (!record(value))
    throw new Error('保存结果无法确认')
  parseGarment(value.garment)
}

export async function confirmRecognitionGarment(attributes: GarmentAttributes, taskId: number): Promise<void> {
  if (!positiveInteger(taskId))
    throw new Error('任务编号无效')
  if (!nonEmptyString(attributes.image_ref))
    throw new Error('请先选择并上传衣物照片')
  const value = await httpPost<unknown>('/api/customer/wardrobe/items', { ...attributes, source: 'recognition', recognition_task_id: taskId }, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || !record(value.garment) || value.garment.recognition_task_id !== taskId
    || value.garment.source !== 'recognition' || value.garment.image_ref !== attributes.image_ref) {
    throw new Error('保存结果无法确认')
  }
  parseGarment(value.garment)
}

export async function updateWardrobeGarment(id: number, attributes: Partial<GarmentAttributes>): Promise<void> {
  if (!positiveInteger(id))
    throw new Error('衣物编号无效')
  const value = await httpPatch<unknown>(`/api/customer/wardrobe/items/${id}`, attributes, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || parseGarment(value.garment).id !== id)
    throw new Error('保存结果无法确认')
}

export async function deleteWardrobeGarment(id: number): Promise<void> {
  if (!positiveInteger(id))
    throw new Error('衣物编号无效')
  const value = await httpDelete<unknown>(`/api/customer/wardrobe/items/${id}`, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || value.garment_id !== id || value.deleted !== true)
    throw new Error('删除结果无法确认，请刷新衣橱检查')
}
