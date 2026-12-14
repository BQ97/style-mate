import { http, httpDelete, httpGet, httpPost } from '@/http/http'

export type WardrobeSource = 'manual' | 'recognition' | 'store_product'
export type SaleStatus = 'available' | 'unavailable' | 'unknown'

export interface WardrobeItem {
  id: number
  image_ref: string | null
  recognition_task_id: number | null
  category: string
  subcategory: string | null
  color: string | null
  secondary_color: string | null
  pattern: string | null
  seasons: string[]
  occasions: string[]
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
  category?: string
  color?: string
  season?: string
  occasion?: string
  source?: WardrobeSource
}

export interface WardrobePage {
  current_page: number
  data: WardrobeItem[]
  last_page: number
  per_page: number
  total: number
}

export type WardrobeItemInput = Pick<WardrobeItem, 'category' | 'source'>
  & Partial<Omit<WardrobeItem, 'id' | 'store_id' | 'customer_id' | 'recognition_task_id' | 'created_at' | 'updated_at'>>
  & { recognition_task_id?: number }

export interface RecognitionTask {
  task_id: number
  status: 'pending' | 'processing' | 'succeeded' | 'failed'
  is_simulated: false
  result: {
    attributes: {
      category: string
      subcategory: string | null
      color: string | null
      secondary_color: string | null
      pattern: string | null
      seasons: string[]
      occasions: string[]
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

export interface WardrobeQuery {
  current_page: number
  per_page: number
  category?: string
  color?: string
  season?: string
  occasion?: string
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
    ...(filters.category ? { category: filters.category } : {}),
    ...(filters.color ? { color: filters.color } : {}),
    ...(filters.season ? { season: filters.season } : {}),
    ...(filters.occasion ? { occasion: filters.occasion } : {}),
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

export function createRecognitionTask(imageRef: string) {
  return httpPost<{ task_id: number, status: RecognitionTask['status'], is_simulated: false }>(
    '/employee/wardrobe/recognition-tasks',
    { image_ref: imageRef },
  )
}

export function getRecognitionTask(taskId: number) {
  return httpGet<RecognitionTask>(`/employee/ai-tasks/${taskId}`)
}
