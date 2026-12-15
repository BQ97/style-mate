import type { GarmentAttributes } from './wardrobe'
import { httpGet, httpPost } from '@/http/http'
import { isPublicImagePath } from './customer-image'

export type RecognitionStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export type CandidateField = 'category' | 'subcategory' | 'color' | 'secondary_color' | 'pattern' | 'gender' | 'top_role' | 'seasons' | 'occasions'
export interface RecognitionResult {
  attributes: Omit<GarmentAttributes, 'image_ref' | 'notes' | 'category'> & { category: string | null }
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
  for (const field of ['category', 'subcategory', 'color', 'secondary_color', 'pattern'] as const) {
    if (attributes[field] !== null && typeof attributes[field] !== 'string')
      throw new Error('识别结果格式无效，请重试或手动录入')
  }
  if (!(attributes.gender === null || (typeof attributes.gender === 'string' && genderValues.includes(attributes.gender as typeof genderValues[number]))))
    throw new Error('识别结果格式无效，请重试或手动录入')
  if (!(attributes.top_role === null || (typeof attributes.top_role === 'string' && topRoleValues.includes(attributes.top_role as typeof topRoleValues[number]))))
    throw new Error('识别结果格式无效，请重试或手动录入')
  for (const field of ['seasons', 'occasions']) {
    if (!Array.isArray(attributes[field]) || !attributes[field].every((item: unknown) => typeof item === 'string'))
      throw new Error('识别结果格式无效，请重试或手动录入')
  }
  for (const field of fields) {
    if (typeof confidence[field] !== 'number' || !Number.isFinite(confidence[field]) || confidence[field] < 0 || confidence[field] > 1)
      throw new Error('识别结果格式无效，请重试或手动录入')
  }
  return {
    attributes: {
      category: attributes.category as string | null,
      subcategory: attributes.subcategory as string | null,
      color: attributes.color as string | null,
      secondary_color: attributes.secondary_color as string | null,
      pattern: attributes.pattern as string | null,
      gender: attributes.gender as 'male' | 'female' | 'unisex' | null,
      top_role: attributes.top_role as 'base' | 'inner' | 'outer' | 'both' | null,
      seasons: attributes.seasons as string[],
      occasions: attributes.occasions as string[],
    },
    confidence: Object.fromEntries(fields.map(field => [field, confidence[field]])) as Record<CandidateField, number>,
    needs_review: value.needs_review,
  }
}
export async function createRecognitionTask(imageRef: string): Promise<{ task_id: number, status: RecognitionStatus }> {
  if (!isPublicImagePath(imageRef))
    throw new Error('请先上传有效图片')
  const value = await httpPost<unknown>('/api/customer/wardrobe/recognition-tasks', { image_ref: imageRef }, undefined, undefined, { hideErrorToast: true })
  if (!record(value) || !positiveId(value.task_id) || !statuses.includes(value.status as string) || value.is_simulated !== false)
    throw new Error('任务创建结果无法确认，请重试')
  return { task_id: value.task_id, status: value.status as RecognitionStatus }
}
export async function getRecognitionTask(id: number): Promise<RecognitionTask> {
  if (!positiveId(id))
    throw new Error('任务编号无效')
  const value = await httpGet<unknown>(`/api/customer/ai-tasks/${id}`, undefined, undefined, { hideErrorToast: true })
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
