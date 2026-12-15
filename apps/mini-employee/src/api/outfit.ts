import { httpDelete, httpGet, httpPost } from '@/http/http'

export type OutfitStatus = 'draft' | 'saved'
export type OutfitTaskStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export type OutfitSource = 'store_wardrobe' | 'store_products' | 'mixed'
export type PlanGender = 'male' | 'female'
export type GarmentGender = 'male' | 'female' | 'unisex'
export type TopRole = 'base' | 'inner' | 'outer' | 'both'

export interface OutfitGenerationInput {
  source: OutfitSource
  occasion: string
  plan_gender: PlanGender
  style?: string
  budget_max?: number
  seasons?: string[]
  excluded_colors?: string[]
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

export interface OutfitItemSnapshot {
  id: number
  image_ref: string | null
  category: string | null
  subcategory: string | null
  color: string | null
  secondary_color: string | null
  pattern: string | null
  gender: GarmentGender | null
  top_role: TopRole | null
  seasons: string[] | null
  occasions: string[] | null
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

export interface Garment {
  id: number
  store_id: number
  customer_id: number | null
  image_ref: string | null
  category: string | null
  subcategory: string | null
  color: string | null
  secondary_color: string | null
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
    && filterGarmentsForPlanGender([garment], planGender).length === 1
    && (garment.source !== 'store_product' || garment.sale_status === 'available')
    && (source !== 'store_products' || garment.source === 'store_product')
    && (source !== 'store_wardrobe' || garment.source !== 'store_product'),
  )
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

export interface ClaimLink {
  id: number
  expires_at: string
  revoked_at: string | null
  created_at: string
}

export interface ServiceDetail {
  service: {
    id: number
    store_id: number
    created_by_employee_id: number
    customer_name: string | null
    customer_phone: string | null
    needs: string | null
    created_at: string
  }
  claim_links: ClaimLink[]
}

export interface ClaimLinkCreated {
  link_id: number
  token: string
  expires_at: string
  url: string
}

export interface ClaimLinkRevoked {
  link_id: number
  revoked: boolean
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

export function getServiceDetail(serviceId: number) {
  return httpGet<ServiceDetail>(`/employee/services/${serviceId}`)
}

export function createServiceClaimLink(serviceId: number, expiresAt: string) {
  return httpPost<ClaimLinkCreated>(`/employee/services/${serviceId}/claim-links`, { expires_at: expiresAt })
}

export function revokeServiceClaimLink(serviceId: number, linkId: number) {
  return httpDelete<ClaimLinkRevoked>(`/employee/services/${serviceId}/claim-links/${linkId}`)
}
