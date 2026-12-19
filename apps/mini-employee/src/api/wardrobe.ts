import type { GarmentGender, TopRole } from '@/api/outfit'
import type { TaxonomySnapshot } from '@/api/taxonomy'
import { http, httpDelete, httpGet, httpPost } from '@/http/http'

export type WardrobeSource = 'manual' | 'recognition' | 'store_product'
export type SaleStatus = 'available' | 'unavailable' | 'unknown'

export interface WardrobeItem extends TaxonomySnapshot {
  id: number
  store_id?: number | null
  image_ref: string | null
  recognition_task_id: number | null
  taxonomy_version_id: number | null
  gender: GarmentGender | null
  top_role: TopRole | null
  source: WardrobeSource
  size: string | null
  brand: string | null
  price: number | string | null
  sale_status: SaleStatus | null
  notes: string | null
  created_at: string | null
  updated_at: string | null
}

export interface WardrobeListFilters {
  current_page: number
  per_page: number
  category_id?: number
  color_id?: number
  season_id?: number
  occasion_id?: number
  source?: WardrobeSource
}

export interface WardrobePage {
  current_page: number
  data: WardrobeItem[]
  last_page: number
  per_page: number
  total: number
}

export interface WardrobeItemInput {
  category_id: number
  source: WardrobeSource
  recognition_task_id?: number
  image_ref?: string
  subcategory_id?: number | null
  color_id?: number | null
  secondary_color_id?: number | null
  pattern_id?: number | null
  gender?: GarmentGender | null
  top_role?: TopRole | null
  season_ids?: number[]
  occasion_ids?: number[]
  size?: string | null
  brand?: string | null
  price?: number | string | null
  sale_status?: SaleStatus | null
  notes?: string | null
}

export interface RecognitionTask {
  task_id: number
  status: 'pending' | 'processing' | 'succeeded' | 'failed'
  is_simulated: false
  result: {
    attributes: TaxonomySnapshot & {
      gender: GarmentGender | null
      top_role: TopRole | null
      brand: string | null
      size: string | null
      price: number | null
    }
    confidence: Record<string, number>
    needs_review: boolean
  } | null
  error_code: string | null
  error_message: string | null
}

function isId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

export function parseRecognitionTask(value: unknown): RecognitionTask {
  if (!value || typeof value !== 'object')
    throw new Error('识别任务响应格式无效')
  const task = value as Record<string, unknown>
  const result = task.result
  const validAttributes = result === null || (typeof result === 'object' && result !== null
    && typeof (result as Record<string, unknown>).attributes === 'object'
    && (result as Record<string, unknown>).attributes !== null)
  if (!isId(task.task_id) || task.is_simulated !== false
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(task.status))
    || !validAttributes
    || !(task.error_code === null || typeof task.error_code === 'string')
    || !(task.error_message === null || typeof task.error_message === 'string')
    || (task.status === 'succeeded' && result === null)) {
    throw new Error('识别任务响应格式无效')
  }
  if (result !== null) {
    const data = result as Record<string, unknown>
    const attributes = data.attributes as Record<string, unknown>
    const confidence = data.confidence
    const nullableString = (value: unknown) => value === null || typeof value === 'string'
    const nullableId = (value: unknown) => value === null || isId(value)
    const stringArray = (value: unknown) => Array.isArray(value) && value.every(item => typeof item === 'string')
    const idArray = (value: unknown) => Array.isArray(value) && value.every(item => isId(item))
    const validConfidence = typeof confidence === 'object'
      && confidence !== null
      && !Array.isArray(confidence)
      && Object.values(confidence).every(value => typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 1)
    if (!nullableString(attributes.category)
      || !nullableId(attributes.category_id)
      || !nullableString(attributes.category_label)
      || !nullableString(attributes.subcategory)
      || !nullableId(attributes.subcategory_id)
      || !nullableString(attributes.subcategory_label)
      || !nullableString(attributes.color)
      || !nullableId(attributes.color_id)
      || !nullableString(attributes.color_label)
      || !nullableString(attributes.secondary_color)
      || !nullableId(attributes.secondary_color_id)
      || !nullableString(attributes.secondary_color_label)
      || !nullableString(attributes.pattern)
      || !nullableId(attributes.pattern_id)
      || !nullableString(attributes.pattern_label)
      || !(attributes.gender === null || attributes.gender === 'male' || attributes.gender === 'female' || attributes.gender === 'unisex')
      || !(attributes.top_role === null || attributes.top_role === 'base' || attributes.top_role === 'inner' || attributes.top_role === 'outer' || attributes.top_role === 'both')
      || !nullableString(attributes.brand)
      || !nullableString(attributes.size)
      || !(attributes.price === null || (typeof attributes.price === 'number' && Number.isFinite(attributes.price)))
      || !stringArray(attributes.seasons)
      || !idArray(attributes.season_ids)
      || !stringArray(attributes.season_labels)
      || !stringArray(attributes.occasions)
      || !idArray(attributes.occasion_ids)
      || !stringArray(attributes.occasion_labels)
      || typeof data.needs_review !== 'boolean'
      || !validConfidence) {
      throw new Error('识别任务响应格式无效')
    }
    if (!('gender' in confidence) || !('top_role' in confidence)) {
      throw new Error('识别任务响应格式无效')
    }
  }
  return value as RecognitionTask
}

export interface WardrobeQuery {
  current_page: number
  per_page: number
  category_id?: number
  color_id?: number
  season_id?: number
  occasion_id?: number
  source?: WardrobeSource
}

export function hasRequiredGarmentImage(imageRef: string | null | undefined, localImage: string) {
  return Boolean((typeof imageRef === 'string' && imageRef.trim()) || localImage.trim())
}

export interface RecognitionSessionScope {
  employeeId: number
  branchId: string
}

export interface RecognitionRecoveryRecord extends RecognitionSessionScope {
  taskId: number
}

interface RecognitionImageRefEntry extends RecognitionRecoveryRecord {
  imageRef: string
}

const recognitionImageRefs = new Map<string, RecognitionImageRefEntry>()

export function isValidRecognitionScope(scope: RecognitionSessionScope | null | undefined): scope is RecognitionSessionScope {
  return Boolean(scope
    && Number.isSafeInteger(scope.employeeId)
    && scope.employeeId > 0
    && typeof scope.branchId === 'string'
    && scope.branchId.length > 0)
}

export function isSameRecognitionScope(left: RecognitionSessionScope | null, right: RecognitionSessionScope | null) {
  return Boolean(left && right && left.employeeId === right.employeeId && left.branchId === right.branchId)
}

function recognitionImageKey(taskId: number, scope: RecognitionSessionScope) {
  return `${scope.employeeId}:${scope.branchId}:${taskId}`
}

export function rememberRecognitionImage(taskId: number, imageRef: string, scope: RecognitionSessionScope) {
  if (!Number.isSafeInteger(taskId) || taskId <= 0 || !imageRef || !isValidRecognitionScope(scope))
    return
  recognitionImageRefs.set(recognitionImageKey(taskId, scope), {
    taskId,
    employeeId: scope.employeeId,
    branchId: scope.branchId,
    imageRef,
  })
}

export function getRememberedRecognitionImage(taskId: number, scope: RecognitionSessionScope) {
  if (!Number.isSafeInteger(taskId) || taskId <= 0 || !isValidRecognitionScope(scope))
    return undefined
  return recognitionImageRefs.get(recognitionImageKey(taskId, scope))?.imageRef
}

export function forgetRecognitionImage(taskId: number, scope: RecognitionSessionScope) {
  if (!Number.isSafeInteger(taskId) || taskId <= 0 || !isValidRecognitionScope(scope))
    return
  recognitionImageRefs.delete(recognitionImageKey(taskId, scope))
}

export function clearRecognitionImagesExcept(scope: RecognitionSessionScope | null) {
  if (!isValidRecognitionScope(scope)) {
    recognitionImageRefs.clear()
    return
  }
  for (const [key, entry] of recognitionImageRefs) {
    if (entry.employeeId !== scope.employeeId || entry.branchId !== scope.branchId)
      recognitionImageRefs.delete(key)
  }
}

export function createRecognitionRecoveryRecord(taskId: number, scope: RecognitionSessionScope): RecognitionRecoveryRecord | null {
  if (!Number.isSafeInteger(taskId) || taskId <= 0 || !isValidRecognitionScope(scope))
    return null
  return { taskId, employeeId: scope.employeeId, branchId: scope.branchId }
}

export function isRecognitionRecoveryRecord(value: unknown): value is RecognitionRecoveryRecord {
  if (typeof value !== 'object' || value === null)
    return false
  const record = value as Partial<RecognitionRecoveryRecord>
  return Number.isSafeInteger(record.taskId)
    && Number(record.taskId) > 0
    && Number.isSafeInteger(record.employeeId)
    && Number(record.employeeId) > 0
    && typeof record.branchId === 'string'
    && record.branchId.length > 0
}

export function matchesRecognitionRecoveryScope(record: RecognitionRecoveryRecord, scope: RecognitionSessionScope) {
  return isValidRecognitionScope(scope)
    && record.employeeId === scope.employeeId
    && record.branchId === scope.branchId
}

export function toWardrobeQuery(filters: WardrobeListFilters): WardrobeQuery {
  return {
    current_page: filters.current_page,
    per_page: filters.per_page,
    ...(filters.category_id ? { category_id: filters.category_id } : {}),
    ...(filters.color_id ? { color_id: filters.color_id } : {}),
    ...(filters.season_id ? { season_id: filters.season_id } : {}),
    ...(filters.occasion_id ? { occasion_id: filters.occasion_id } : {}),
    ...(filters.source ? { source: filters.source } : {}),
  }
}

export function getWardrobeItems(filters: WardrobeListFilters) {
  return httpGet<WardrobePage>('/employee/wardrobe/items', toWardrobeQuery(filters))
}

export function getWardrobeItem(garmentId: number) {
  return httpGet<{ garment: WardrobeItem }>(`/employee/wardrobe/items/${garmentId}`)
}

export function createWardrobeItem(input: WardrobeItemInput) {
  return httpPost<{ garment: WardrobeItem }>('/employee/wardrobe/items', input)
}

export function updateWardrobeItem(garmentId: number, input: Partial<WardrobeItemInput>) {
  return http<{ garment: WardrobeItem }>({
    url: `/employee/wardrobe/items/${garmentId}`,
    method: 'PATCH' as unknown as UniApp.RequestOptions['method'],
    data: input,
  })
}

export function deleteWardrobeItem(garmentId: number) {
  return httpDelete<{ garment_id: number, deleted: boolean }>(`/employee/wardrobe/items/${garmentId}`)
}

export async function createRecognitionTask(imageRef: string): Promise<{ task_id: number, status: RecognitionTask['status'], is_simulated: false }> {
  const value = await httpPost<unknown>(
    '/employee/wardrobe/recognition-tasks',
    { image_ref: imageRef },
  )
  if (!value || typeof value !== 'object')
    throw new Error('识别任务创建响应格式无效')
  const task = value as Record<string, unknown>
  if (!isId(task.task_id) || task.is_simulated !== false
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(task.status))) {
    throw new Error('识别任务创建响应格式无效')
  }
  return task as unknown as { task_id: number, status: RecognitionTask['status'], is_simulated: false }
}

export async function getRecognitionTask(taskId: number): Promise<RecognitionTask> {
  const task = parseRecognitionTask(await httpGet<unknown>(`/employee/ai-tasks/${taskId}`))
  if (task.task_id !== taskId)
    throw new Error('识别任务编号不匹配')
  return task
}
