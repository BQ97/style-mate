import type { TaxonomySnapshot } from '@/api/taxonomy'
import { http, httpGet, httpPost } from '@/http/http'

export { createServiceClaimLink, getServiceDetail, revokeServiceClaimLink } from './service'
export type { ClaimLink, ClaimLinkCreated, ClaimLinkRevoked, ServiceDetail } from './service'

export type OutfitStatus = 'draft' | 'saved'
export type OutfitTaskStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export type OutfitSource = 'store_wardrobe' | 'store_products' | 'mixed'
export type PlanGender = 'male' | 'female'
export type GarmentGender = 'male' | 'female' | 'unisex'
export type TopRole = 'base' | 'inner' | 'outer' | 'both'

export interface OutfitGenerationInput {
  source: OutfitSource
  occasion_id: number
  plan_gender: PlanGender
  style?: string
  budget_max?: number
  season_ids?: number[]
  preferred_color_ids?: number[]
  excluded_color_ids?: number[]
  garment_ids?: number[]
}

export interface OutfitPlanItem {
  garment_id: number
  position: number
  reason: string
}

export interface OutfitPlanResult {
  items: OutfitPlanItem[]
  description: string
  plan_gender: PlanGender
}

export interface OutfitTask {
  task_id: number
  status: OutfitTaskStatus
  is_simulated?: false
  result: OutfitPlanResult | null
  error_code: string | null
  error_message: string | null
}

export interface OutfitGenerationCreated {
  task_id: number
  status: OutfitTaskStatus
  is_simulated: false
}

export interface OutfitRecord {
  id: number
  store_id: number
  customer_id: number | null
  status: OutfitStatus
  title: string | null
  description: string | null
  plan_gender: PlanGender | null
  conditions: Record<string, unknown> | null
  service_id: number | null
  mannequin_image_ref: string | null
  created_at: string
  updated_at: string
}

export interface OutfitItemSnapshot extends TaxonomySnapshot {
  id: number
  image_ref: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  source: string
  size: string | null
  brand: string | null
  price: number | string | null
  sale_status: string | null
}

export interface OutfitItem {
  garment_id: number
  position: number
  item_snapshot: OutfitItemSnapshot
}

export interface OutfitDetail {
  outfit: OutfitRecord
  items: OutfitItem[]
}

export interface OutfitPage {
  current_page: number
  data: OutfitRecord[]
  last_page: number
  per_page: number
  total: number
}

export interface Garment extends TaxonomySnapshot {
  id: number
  store_id: number
  customer_id: number | null
  image_ref: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  source: 'manual' | 'recognition' | 'store_product' | string
  sale_status: string | null
  price: number | string | null
}

export interface GarmentPage {
  current_page: number
  data: Garment[]
  last_page: number
  per_page: number
  total: number
}

export function areGarmentsEligibleForOutfit(
  garments: Garment[],
  source: OutfitSource,
  storeId: number,
  planGender: PlanGender,
): boolean {
  return garments.length > 0 && garments.every(garment =>
    garment.store_id === storeId
    && typeof garment.image_ref === 'string'
    && garment.image_ref.trim() !== ''
    && filterGarmentsForPlanGender([garment], planGender).length === 1
    && (garment.source !== 'store_product' || garment.sale_status === 'available')
    && (source !== 'store_products' || garment.source === 'store_product')
    && (source !== 'store_wardrobe' || garment.source !== 'store_product'),
  )
}

const PANTS_SUBCATEGORIES = new Set([
  'pant',
  'pants',
  'trouser',
  'trousers',
  'jeans',
  'shorts',
  'leggings',
  'legging',
  'slacks',
  'chinos',
  'joggers',
  'sweatpants',
  'culottes',
  '裤子',
  '长裤',
  '短裤',
  '牛仔裤',
  '阔腿裤',
  '运动裤',
  '休闲裤',
  '西裤',
  '打底裤',
  '紧身裤',
  '喇叭裤',
  '铅笔裤',
  '工装裤',
  '背带裤',
  '五分裤',
  '七分裤',
  '九分裤',
  '安全裤',
  '卫裤',
  '沙滩裤',
  '灯笼裤',
  '哈伦裤',
  '裤装',
])
const SKIRT_SUBCATEGORIES = new Set([
  'skirt',
  'skirts',
  'miniskirt',
  'midiskirt',
  'maxiskirt',
  '半身裙',
  '半裙',
  '短裙',
  '中裙',
  '长裙',
  '中长裙',
  '中长半身裙',
  '长半身裙',
  '短半身裙',
  '迷你裙',
  '百褶裙',
  'a字裙',
  '包臀裙',
  '伞裙',
  '直筒裙',
  '铅笔裙',
  '牛仔裙',
  '纱裙',
  '高腰裙',
  '开叉裙',
  '蛋糕裙',
  '鱼尾裙',
  '蓬蓬裙',
])
const STOCKINGS_SUBCATEGORIES = new Set([
  'stocking',
  'stockings',
  'tights',
  'pantyhose',
  'hosiery',
  '丝袜',
  '裤袜',
  '长筒袜',
  '连裤袜',
  '打底袜',
  '长筒丝袜',
])

function normalizedSubcategory(garment: Garment) {
  return (garment.subcategory ?? '').trim().toLocaleLowerCase()
}

function isPants(garment: Garment) {
  return garment.category === 'bottoms' && PANTS_SUBCATEGORIES.has(normalizedSubcategory(garment))
}

function isSkirt(garment: Garment) {
  const category = garment.category
  return category === 'skirts'
    || (category === 'bottoms' && SKIRT_SUBCATEGORIES.has(normalizedSubcategory(garment)))
}

function isStockings(garment: Garment) {
  return ['accessories', 'bottoms'].includes(garment.category ?? '')
    && STOCKINGS_SUBCATEGORIES.has(normalizedSubcategory(garment))
}

function isDress(garment: Garment) {
  return garment.category === 'dresses'
}

function isSingleTop(garment: Garment) {
  return ['tops', 'outerwear'].includes(garment.category ?? '')
    && ['base', 'inner', 'both'].includes(garment.top_role ?? '')
}

function isInner(garment: Garment) {
  return ['tops', 'outerwear'].includes(garment.category ?? '')
    && ['inner', 'both'].includes(garment.top_role ?? '')
}

function isOuter(garment: Garment) {
  return ['tops', 'outerwear'].includes(garment.category ?? '')
    && ['outer', 'both'].includes(garment.top_role ?? '')
}

function isValidBottomPart(garments: Garment[], planGender: PlanGender) {
  if (garments.length === 1)
    return isPants(garments[0]) || (planGender === 'female' && isSkirt(garments[0]))
  return planGender === 'female' && garments.length === 2
    && ((isSkirt(garments[0]) && isStockings(garments[1]))
      || (isSkirt(garments[1]) && isStockings(garments[0])))
}

export function isValidOutfitComposition(garments: Garment[], planGender: PlanGender) {
  if (garments.length === 0 || garments.length > 4
    || garments.some(garment => filterGarmentsForPlanGender([garment], planGender).length !== 1)
    || new Set(garments.map(garment => garment.id)).size !== garments.length) {
    return false
  }

  if (planGender === 'female' && (garments.length === 1 && isDress(garments[0])))
    return true
  if (planGender === 'female' && garments.length === 2
    && ((isDress(garments[0]) && isStockings(garments[1]))
      || (isDress(garments[1]) && isStockings(garments[0])))) {
    return true
  }

  for (let index = 0; index < garments.length; index++) {
    const top = garments[index]
    if (!isSingleTop(top))
      continue
    if (isValidBottomPart(garments.filter((_, itemIndex) => itemIndex !== index), planGender))
      return true
  }

  for (let innerIndex = 0; innerIndex < garments.length; innerIndex++) {
    if (!isInner(garments[innerIndex]))
      continue
    for (let outerIndex = 0; outerIndex < garments.length; outerIndex++) {
      if (outerIndex === innerIndex || !isOuter(garments[outerIndex])
        || garments[outerIndex].id === garments[innerIndex].id) {
        continue
      }
      const bottom = garments.filter((_, index) => index !== innerIndex && index !== outerIndex)
      if (isValidBottomPart(bottom, planGender))
        return true
    }
  }

  return false
}

export function filterGarmentsForPlanGender(garments: Garment[], planGender: PlanGender): Garment[] {
  return garments.filter(garment => garment.gender === 'unisex' || garment.gender === planGender)
}

export interface OutfitRenderTask {
  task_id: number
  status: OutfitTaskStatus
  is_simulated?: false
  outfit_id: number | null
  outfit: Pick<OutfitRecord, 'id' | 'title' | 'status'> | null
  result: { image_ref: string } | null
  error_code: string | null
  error_message: string | null
}

export interface OutfitRenderCreated {
  task_id: number
  status: OutfitTaskStatus
  is_simulated: false
}

export interface SavedOutfitResponse {
  outfit_id: number
  status: 'saved'
}

export function parseOutfitPlanResult(value: unknown): OutfitPlanResult | null {
  if (!value || typeof value !== 'object')
    return null

  const result = value as Partial<OutfitPlanResult>
  if (typeof result.description !== 'string' || (result.plan_gender !== 'male' && result.plan_gender !== 'female')
    || !Array.isArray(result.items) || result.items.length === 0 || result.items.length > 4) {
    return null
  }

  const items: OutfitPlanItem[] = []
  const garmentIds = new Set<number>()
  const positions = new Set<number>()

  for (const candidate of result.items) {
    if (!candidate || typeof candidate !== 'object')
      return null

    const item = candidate as Partial<OutfitPlanItem>
    if (!Number.isSafeInteger(item.garment_id) || (item.garment_id ?? 0) < 1
      || !Number.isSafeInteger(item.position) || (item.position ?? -1) < 0
      || typeof item.reason !== 'string'
      || garmentIds.has(item.garment_id as number)
      || positions.has(item.position as number)) {
      return null
    }

    garmentIds.add(item.garment_id as number)
    positions.add(item.position as number)
    items.push({
      garment_id: item.garment_id as number,
      position: item.position as number,
      reason: item.reason,
    })
  }

  return {
    description: result.description,
    plan_gender: result.plan_gender,
    items: items.sort((left, right) => left.position - right.position),
  }
}

export function createOutfitGeneration(input: OutfitGenerationInput) {
  return httpPost<OutfitGenerationCreated>('/employee/outfit-generations', input)
}

export function getOutfitGeneration(taskId: number) {
  return httpGet<OutfitTask>(`/employee/outfit-generations/${taskId}`)
}

export function listOutfits(query: { current_page: number, per_page: number }) {
  return httpGet<OutfitPage>('/employee/outfits', query)
}

export function getOutfit(outfitId: number) {
  return httpGet<OutfitDetail>(`/employee/outfits/${outfitId}`)
}

export function createOutfitDraft(input: {
  title: string
  description: string
  plan_gender: PlanGender
  conditions: Record<string, unknown>
  items: Array<{ garment_id: number, position: number }>
}) {
  return httpPost<OutfitDetail>('/employee/outfits', input)
}

export function updateOutfitDraft(outfitId: number, input: Partial<{
  title: string | null
  description: string | null
  plan_gender: PlanGender
  conditions: Record<string, unknown>
  items: Array<{ garment_id: number, position: number }>
}>) {
  return http<OutfitDetail>({
    url: `/employee/outfits/${outfitId}`,
    method: 'PATCH' as unknown as UniApp.RequestOptions['method'],
    data: input,
  })
}

export function saveOutfit(outfitId: number) {
  return httpPost<SavedOutfitResponse>(`/employee/outfits/${outfitId}/save`, {})
}

export function listStoreGarments(query: {
  current_page: number
  per_page: number
  source?: 'store_product'
}) {
  return httpGet<GarmentPage>('/employee/wardrobe/items', query)
}

export function getStoreGarment(garmentId: number) {
  return httpGet<{ garment: Garment }>(`/employee/wardrobe/items/${garmentId}`)
}

export function createMannequinRender(outfitId: number) {
  return httpPost<OutfitRenderCreated>(`/employee/outfits/${outfitId}/mannequin-renders`, {})
}

export function getMannequinRender(taskId: number) {
  return httpGet<OutfitRenderTask>(`/employee/outfit-renders/${taskId}`)
}
