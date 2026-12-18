import type { TaxonomySnapshot } from './taxonomy'
import type { TopRole } from './wardrobe'
import { httpGet, httpPatch } from '@/http/http'
import { parseTaxonomySnapshot } from './taxonomy'

export interface StylePreferences {
  occasion_ids: number[]
  occasion_labels: string[]
  styles: string[]
  preferred_color_ids: number[]
  preferred_color_labels: string[]
  avoided_color_ids: number[]
  avoided_color_labels: string[]
  season_ids: number[]
  season_labels: string[]
  budget_max: string | number | null
  size_preferences: string[]
}

export interface PreferencesInput {
  occasion_ids: number[]
  styles: string[]
  preferred_color_ids: number[]
  avoided_color_ids: number[]
  season_ids: number[]
  budget_max: string | number | null
  size_preferences: string[]
}

export interface StoreProduct extends TaxonomySnapshot {
  id: number
  store_id: number
  customer_id: null
  source: 'store_product'
  sale_status: 'available'
  image_ref: string | null
  gender: 'male' | 'female' | 'unisex' | null
  top_role: TopRole | null
  price: string | number | null
}

export interface ProductFilters {
  category_id?: number
  color_id?: number
  min_price?: number
  max_price?: number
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

function stringArray(value: unknown): value is string[] {
  return Array.isArray(value) && value.every(item => typeof item === 'string')
}

function idLabels(ids: unknown, labels: unknown): ids is number[] {
  return Array.isArray(ids) && Array.isArray(labels)
    && ids.every(positiveInteger) && labels.every(label => typeof label === 'string' && label.trim() !== '')
    && ids.length === labels.length && new Set(ids).size === ids.length
}

function money(value: unknown): value is string | number | null {
  return value === null || ((typeof value === 'number' || (typeof value === 'string' && value.trim() !== '')) && Number.isFinite(Number(value)) && Number(value) >= 0)
}

export function parsePreferences(value: unknown): StylePreferences {
  if (!record(value) || !record(value.preferences))
    throw new Error('偏好数据格式无效')
  const p = value.preferences
  if (!idLabels(p.occasion_ids, p.occasion_labels)
    || !idLabels(p.preferred_color_ids, p.preferred_color_labels)
    || !idLabels(p.avoided_color_ids, p.avoided_color_labels)
    || !idLabels(p.season_ids, p.season_labels)
    || !stringArray(p.styles) || !stringArray(p.size_preferences) || !money(p.budget_max)) {
    throw new Error('偏好数据格式无效')
  }
  return {
    occasion_ids: p.occasion_ids,
    occasion_labels: p.occasion_labels as string[],
    styles: p.styles,
    preferred_color_ids: p.preferred_color_ids,
    preferred_color_labels: p.preferred_color_labels as string[],
    avoided_color_ids: p.avoided_color_ids,
    avoided_color_labels: p.avoided_color_labels as string[],
    season_ids: p.season_ids,
    season_labels: p.season_labels as string[],
    budget_max: p.budget_max,
    size_preferences: p.size_preferences,
  }
}

export async function getPreferences() {
  return parsePreferences(await httpGet<unknown>('/customer/system/preferences', undefined, undefined, { hideErrorToast: true }))
}

export async function updatePreferences(preferences: PreferencesInput) {
  return parsePreferences(await httpPatch<unknown>('/customer/system/preferences', { ...preferences }, undefined, undefined, { hideErrorToast: true }))
}

export async function getProducts(page: number, filters: ProductFilters = {}) {
  const perPage = 20
  const value = await httpGet<unknown>('/customer/products', { current_page: page, per_page: perPage, ...filters }, undefined, { hideErrorToast: true })
  if (!record(value) || !Array.isArray(value.data) || value.current_page !== page || value.per_page !== perPage || !positiveInteger(value.last_page))
    throw new Error('门店商品分页数据格式无效')
  const products = value.data.map((item: unknown): StoreProduct => {
    if (!record(item) || !positiveInteger(item.id) || !positiveInteger(item.store_id) || item.customer_id !== null
      || item.source !== 'store_product' || item.sale_status !== 'available'
      || !nullableString(item.image_ref) || !money(item.price)
      || !(item.gender === null || item.gender === undefined || ['male', 'female', 'unisex'].includes(item.gender as string))
      || !(item.top_role === null || item.top_role === undefined || ['base', 'inner', 'outer', 'both'].includes(item.top_role as string))) {
      throw new Error('门店商品数据格式无效')
    }
    let snapshot: TaxonomySnapshot
    try {
      snapshot = parseTaxonomySnapshot(item, { requireCategory: true })
    }
    catch {
      throw new Error('门店商品数据格式无效')
    }
    return {
      ...snapshot,
      id: item.id,
      store_id: item.store_id,
      customer_id: null,
      source: 'store_product',
      sale_status: 'available',
      image_ref: item.image_ref,
      gender: (item.gender ?? null) as StoreProduct['gender'],
      top_role: (item.top_role ?? null) as TopRole | null,
      price: item.price,
    }
  })
  return { data: products, lastPage: value.last_page }
}
