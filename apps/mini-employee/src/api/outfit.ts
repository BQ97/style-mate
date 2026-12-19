import type { TaxonomySnapshot } from '@/api/taxonomy'
import { httpGet, httpPost } from '@/http/http'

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
  outfit_id: number | null
  summary: string
  result: (OutfitPlanResult & { outfit_id?: number | null, summary?: string }) | null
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
  summary?: string | null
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
  summary?: string
}

export function parseOutfitTask(value: unknown): OutfitTask {
  if (!value || typeof value !== 'object')
    throw new Error('搭配任务数据格式无效')
  const raw = value as Record<string, unknown>
  if (typeof raw.task_id !== 'number' || !Number.isSafeInteger(raw.task_id) || raw.task_id <= 0
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(raw.status))
    || raw.is_simulated !== false
    || !(raw.error_code === null || typeof raw.error_code === 'string')
    || !(raw.error_message === null || typeof raw.error_message === 'string')) {
    throw new Error('搭配任务数据格式无效')
  }
  const status = raw.status as OutfitTaskStatus
  const summary = typeof raw.summary === 'string' ? raw.summary : ''
  const resultValue = raw.result
  if (status === 'succeeded') {
    const parsed = parseOutfitPlanResult(resultValue)
    if (!parsed)
      throw new Error('搭配结果格式无效')
    const rawResult = resultValue as Record<string, unknown>
    const outfitId = raw.outfit_id ?? rawResult.outfit_id
    if (typeof outfitId !== 'number' || !Number.isSafeInteger(outfitId) || outfitId <= 0)
      throw new Error('搭配结果缺少方案编号')
    return {
      task_id: raw.task_id,
      status,
      outfit_id: outfitId,
      summary: typeof rawResult.summary === 'string' && rawResult.summary ? rawResult.summary : summary,
      result: { ...parsed, outfit_id: outfitId },
      error_code: raw.error_code as string | null,
      error_message: raw.error_message as string | null,
    }
  }
  if (resultValue !== null)
    throw new Error('搭配任务数据格式无效')
  return {
    task_id: raw.task_id,
    status,
    outfit_id: null,
    summary,
    result: null,
    error_code: raw.error_code as string | null,
    error_message: raw.error_message as string | null,
  }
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

export async function createOutfitGeneration(input: OutfitGenerationInput): Promise<OutfitGenerationCreated> {
  const value = await httpPost<unknown>('/employee/outfit-generations', input)
  if (!value || typeof value !== 'object')
    throw new Error('任务提交结果无法确认，请检查后再试')
  const raw = value as Record<string, unknown>
  if (typeof raw.task_id !== 'number' || !Number.isSafeInteger(raw.task_id) || raw.task_id <= 0
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(raw.status))
    || raw.is_simulated !== false) {
    throw new Error('任务提交结果无法确认，请检查后再试')
  }
  return { task_id: raw.task_id, status: raw.status as OutfitTaskStatus, is_simulated: false }
}

export async function getOutfitGeneration(taskId: number) {
  const task = parseOutfitTask(await httpGet<unknown>(`/employee/outfit-generations/${taskId}`))
  if (task.task_id !== taskId)
    throw new Error('任务编号不匹配')
  return task
}

export async function saveOutfit(outfitId: number): Promise<SavedOutfitResponse> {
  const value = await httpPost<unknown>(`/employee/outfits/${outfitId}/save`, {})
  if (!value || typeof value !== 'object')
    throw new Error('保存结果无法确认，请重试')
  const raw = value as Record<string, unknown>
  if (raw.outfit_id !== outfitId || raw.status !== 'saved')
    throw new Error('保存结果无法确认，请重试')
  return {
    outfit_id: outfitId,
    status: 'saved',
    ...(typeof raw.summary === 'string' ? { summary: raw.summary } : {}),
  }
}

export function listStoreGarments(query: {
  current_page: number
  per_page: number
  source?: 'store_product'
}) {
  return httpGet<GarmentPage>('/employee/wardrobe/items', query)
}
