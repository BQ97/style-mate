import { httpGet, httpPatch } from '@/http/http'

export interface StylePreferences {
  occasions: string[]
  styles: string[]
  preferred_colors: string[]
  avoided_colors: string[]
  seasons: string[]
  budget_max: string | number | null
  size_preferences: string[]
}

export interface StoreProduct {
  id: number
  store_id: number
  customer_id: null
  source: 'store_product'
  sale_status: 'available'
  category: string
  color: string | null
  image_ref: string | null
  gender: 'male' | 'female' | 'unisex' | null
  price: string | number | null
}

export interface ProductFilters {
  category?: string
  color?: string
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

function money(value: unknown): value is string | number | null {
  return value === null || ((typeof value === 'number' || (typeof value === 'string' && value.trim() !== '')) && Number.isFinite(Number(value)) && Number(value) >= 0)
}

export function parsePreferences(value: unknown): StylePreferences {
  if (!record(value) || !record(value.preferences))
    throw new Error('偏好数据格式无效')
  const p = value.preferences
  if (!stringArray(p.occasions) || !stringArray(p.styles)
    || !stringArray(p.preferred_colors) || !stringArray(p.avoided_colors)
    || !stringArray(p.seasons) || !stringArray(p.size_preferences) || !money(p.budget_max)) {
    throw new Error('偏好数据格式无效')
  }
  return {
    occasions: p.occasions,
    styles: p.styles,
    preferred_colors: p.preferred_colors,
    avoided_colors: p.avoided_colors,
    seasons: p.seasons,
    budget_max: p.budget_max,
    size_preferences: p.size_preferences,
  }
}

export async function getPreferences() {
  return parsePreferences(await httpGet<unknown>('/api/customer/system/preferences', undefined, undefined, { hideErrorToast: true }))
}

export async function updatePreferences(preferences: StylePreferences) {
  return parsePreferences(await httpPatch<unknown>('/api/customer/system/preferences', { ...preferences }, undefined, undefined, { hideErrorToast: true }))
}

export async function getProducts(page: number, filters: ProductFilters = {}) {
  const perPage = 20
  const value = await httpGet<unknown>('/api/customer/products', { current_page: page, per_page: perPage, ...filters }, undefined, { hideErrorToast: true })
  if (!record(value) || !Array.isArray(value.data) || value.current_page !== page || value.per_page !== perPage || !positiveInteger(value.last_page))
    throw new Error('门店商品分页数据格式无效')
  const products = value.data.map((item: unknown): StoreProduct => {
    if (!record(item) || !positiveInteger(item.id) || !positiveInteger(item.store_id) || item.customer_id !== null
      || item.source !== 'store_product' || item.sale_status !== 'available' || typeof item.category !== 'string'
      || !item.category || !nullableString(item.color) || !nullableString(item.image_ref) || !money(item.price)
      || !(item.gender === null || item.gender === undefined || ['male', 'female', 'unisex'].includes(item.gender as string))) {
      throw new Error('门店商品数据格式无效')
    }
    return {
      id: item.id,
      store_id: item.store_id,
      customer_id: null,
      source: 'store_product',
      sale_status: 'available',
      category: item.category,
      color: item.color,
      image_ref: item.image_ref,
      gender: (item.gender ?? null) as StoreProduct['gender'],
      price: item.price,
    }
  })
  return { data: products, lastPage: value.last_page }
}
