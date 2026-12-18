import type { TaxonomySnapshot } from './taxonomy'
import { httpGet, httpPost } from '@/http/http'
import { isPublicImagePath } from './customer-image'
import { parseTaxonomySnapshot } from './taxonomy'

export type RecognitionStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export type CandidateField = 'category' | 'subcategory' | 'color' | 'secondary_color' | 'pattern' | 'gender' | 'top_role' | 'seasons' | 'occasions'
export interface RecognitionAttributes extends TaxonomySnapshot {
  gender: 'male' | 'female' | 'unisex' | null
  top_role: 'base' | 'inner' | 'outer' | 'both' | null
}
export interface RecognitionResult {
  attributes: RecognitionAttributes
  confidence: Record<CandidateField, number>
  needs_review: boolean
}
export interface RecognitionTask {
  task_id: number
  status: RecognitionStatus
  result: RecognitionResult | null
  error_code: string | null
  error_message: string | null
}

const fields = ['category', 'subcategory', 'color', 'secondary_color', 'pattern', 'gender', 'top_role', 'seasons', 'occasions'] as const
const genderValues = ['male', 'female', 'unisex'] as const
const topRoleValues = ['base', 'inner', 'outer', 'both'] as const
const statuses = ['pending', 'processing', 'succeeded', 'failed']
function record(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}
function positiveId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}
function result(value: unknown): RecognitionResult {
  if (!record(value) || !record(value.attributes) || !record(value.confidence) || typeof value.needs_review !== 'boolean')
    throw new Error('识别结果格式无效，请重试或手动录入')
  const attributes = value.attributes
  const confidence = value.confidence
  if (!(attributes.gender === null || (typeof attributes.gender === 'string' && genderValues.includes(attributes.gender as typeof genderValues[number]))))
    throw new Error('识别结果格式无效，请重试或手动录入')
  if (!(attributes.top_role === null || (typeof attributes.top_role === 'string' && topRoleValues.includes(attributes.top_role as typeof topRoleValues[number]))))
    throw new Error('识别结果格式无效，请重试或手动录入')
  for (const field of fields) {
    if (typeof confidence[field] !== 'number' || !Number.isFinite(confidence[field]) || confidence[field] < 0 || confidence[field] > 1)
      throw new Error('识别结果格式无效，请重试或手动录入')
  }
  let snapshot: TaxonomySnapshot
  try {
    snapshot = parseTaxonomySnapshot(attributes)
  }
  catch {
    throw new Error('识别结果格式无效，请重试或手动录入')
  }
  return {
    attributes: {
      ...snapshot,
      gender: attributes.gender as 'male' | 'female' | 'unisex' | null,
      top_role: attributes.top_role as 'base' | 'inner' | 'outer' | 'both' | null,
    },
    confidence: Object.fromEntries(fields.map(field => [field, confidence[field]])) as Record<CandidateField, number>,
    needs_review: value.needs_review,
  }
}
export async function createRecognitionTask(imageRef: string): Promise<{ task_id: number, status: RecognitionStatus }> {
  if (!isPublicImagePath(imageRef))
    throw new Error('请先上传有效图片')
  const value = await httpPost<unknown>('/customer/wardrobe/recognition-tasks', { image_ref: imageRef }, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || !positiveId(value.task_id) || !statuses.includes(value.status as string) || value.is_simulated !== false)
    throw new Error('任务创建结果无法确认，请重试')
  return { task_id: value.task_id, status: value.status as RecognitionStatus }
}
export function parseRecognitionUpload(statusCode: number, body: string): { task_id: number, status: RecognitionStatus, image_ref: string } {
  if (statusCode === 401)
    throw new Error('登录已失效，请重新登录后重试')
  let envelope: unknown
  try {
    envelope = JSON.parse(body)
  }
  catch { throw new Error('识别任务响应格式无效') }
  if (!record(envelope) || envelope.ret !== 200 || !record(envelope.data)) {
    throw new Error('衣物上传并识别失败，请重试')
  }
  const value = envelope.data
  if (statusCode < 200 || statusCode >= 300 || !positiveId(value.task_id)
    || !statuses.includes(value.status as string) || value.is_simulated !== false
    || !isPublicImagePath(value.image_url)) {
    throw new Error('识别任务响应格式无效')
  }
  return { task_id: value.task_id, status: value.status as RecognitionStatus, image_ref: value.image_url }
}
export async function getRecognitionTask(id: number): Promise<RecognitionTask> {
  if (!positiveId(id))
    throw new Error('任务编号无效')
  const value = await httpGet<unknown>(`/customer/ai-tasks/${id}`, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || value.task_id !== id || !statuses.includes(value.status as string) || value.is_simulated !== false
    || (value.error_code !== null && typeof value.error_code !== 'string')
    || (value.error_message !== null && typeof value.error_message !== 'string')
    || (value.status !== 'succeeded' && value.result !== null)) {
    throw new Error('任务响应格式无效，请重试')
  }
  return {
    task_id: id,
    status: value.status as RecognitionStatus,
    result: value.status === 'succeeded' ? result(value.result) : null,
    error_code: value.error_code as string | null,
    error_message: value.error_message as string | null,
  }
}
