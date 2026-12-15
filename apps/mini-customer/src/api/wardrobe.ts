import { httpDelete, httpGet, httpPatch, httpPost } from '@/http/http'

export type GarmentGender = 'male' | 'female' | 'unisex'
export type TopRole = 'base' | 'inner' | 'outer' | 'both'

export interface Garment {
  id: number
  customer_id: number
  store_id: null
  image_ref: string | null
  category: string
  subcategory: string | null
  color: string | null
  secondary_color: string | null
  pattern: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  seasons: string[]
  occasions: string[]
  source: 'manual' | 'recognition'
  notes: string | null
}

export interface WardrobeFilters {
  category?: string
  color?: string
  season?: string
  occasion?: string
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
  category: string
  subcategory: string | null
  color: string | null
  secondary_color: string | null
  pattern: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  seasons: string[]
  occasions: string[]
  notes: string | null
}

function record(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}
function positiveInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}
function nullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string'
}
function strings(value: unknown): value is string[] {
  return Array.isArray(value) && value.every(item => typeof item === 'string')
}
function nullableEnum<T extends string>(value: unknown, values: readonly T[]): value is T | null {
  return value === null || (typeof value === 'string' && values.includes(value as T))
}
function parseGarment(value: unknown): Garment {
  if (!record(value) || !positiveInteger(value.id) || !positiveInteger(value.customer_id) || value.store_id !== null
    || !nullableString(value.image_ref) || typeof value.category !== 'string' || !value.category
    || !nullableString(value.subcategory) || !nullableString(value.color) || !nullableString(value.secondary_color)
    || !nullableString(value.pattern)
    || !nullableEnum(value.gender, ['male', 'female', 'unisex'] as const)
    || !nullableEnum(value.top_role, ['base', 'inner', 'outer', 'both'] as const)
    || !strings(value.seasons) || !strings(value.occasions)
    || (value.source !== 'manual' && value.source !== 'recognition') || !nullableString(value.notes)) {
    throw new Error('衣物数据格式无效')
  }
  return {
    id: value.id,
    customer_id: value.customer_id,
    store_id: null,
    image_ref: value.image_ref,
    category: value.category,
    subcategory: value.subcategory,
    color: value.color,
    secondary_color: value.secondary_color,
    pattern: value.pattern,
    gender: value.gender,
    top_role: value.top_role,
    seasons: value.seasons,
    occasions: value.occasions,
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
  const value = await httpPost<unknown>('/api/customer/wardrobe/items', { ...attributes, source: 'manual' }, undefined, undefined, { hideErrorToast: true })
  if (!record(value))
    throw new Error('保存结果无法确认')
  parseGarment(value.garment)
}

export async function confirmRecognitionGarment(attributes: GarmentAttributes, taskId: number): Promise<void> {
  if (!positiveInteger(taskId))
    throw new Error('任务编号无效')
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
