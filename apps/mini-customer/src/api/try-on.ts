import { isPublicImagePath } from '@/api/customer-image'
import { httpDelete, httpGet, httpPost } from '@/http/http'

export type TryOnStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export interface TryOnTask {
  task_id: number
  status: TryOnStatus
  outfit_id: number | null
  result: { image_ref: string } | null
  error_code: string | null
  error_message: string | null
}
export type TryOnInput = { person_image_ref: string } & (
  { outfit_id: number, garment_ids?: never } | { garment_ids: number[], outfit_id?: never }
)

function record(v: unknown): v is Record<string, unknown> {
  return !!v && typeof v === 'object' && !Array.isArray(v)
}
export function validId(v: unknown): v is number {
  return typeof v === 'number' && Number.isSafeInteger(v) && v > 0
}
export function routeId(v: unknown): number | null {
  if (typeof v !== 'string' || !/^[1-9]\d*$/.test(v))
    return null
  const id = Number(v)
  return validId(id) ? id : null
}
function status(v: unknown): v is TryOnStatus {
  return v === 'pending' || v === 'processing' || v === 'succeeded' || v === 'failed'
}
function nullable(v: unknown): v is string | null {
  return v === null || typeof v === 'string'
}
export function validateTryOnInput(input: TryOnInput): void {
  if (!isPublicImagePath(input.person_image_ref))
    throw new Error('请先上传本人照片')
  const outfit = input.outfit_id !== undefined
  const garments = input.garment_ids !== undefined
  if (outfit === garments)
    throw new Error('请选择方案或衣物，不能同时选择')
  if (outfit && !validId(input.outfit_id))
    throw new Error('方案编号无效')
  if (garments && (!Array.isArray(input.garment_ids) || input.garment_ids.length < 1 || input.garment_ids.length > 4
    || !input.garment_ids.every(validId) || new Set(input.garment_ids).size !== input.garment_ids.length)) {
    throw new Error('请选择 1–4 件不同的衣物')
  }
}
export function parseTryOnTask(v: unknown): TryOnTask {
  if (!record(v) || !validId(v.task_id) || !status(v.status) || v.is_simulated !== false
    || !(v.outfit_id === null || validId(v.outfit_id)) || !nullable(v.error_code) || !nullable(v.error_message)
    || (v.status === 'succeeded'
      ? !record(v.result) || !isPublicImagePath(v.result.image_ref)
      : v.result !== null)) {
    throw new Error('试穿任务数据格式无效')
  }
  return {
    task_id: v.task_id,
    status: v.status,
    outfit_id: v.outfit_id as number | null,
    result: v.status === 'succeeded' ? { image_ref: (v.result as { image_ref: string }).image_ref } : null,
    error_code: v.error_code,
    error_message: v.error_message,
  }
}
export async function createTryOnTask(input: TryOnInput): Promise<number> {
  validateTryOnInput(input)
  const v = await httpPost<unknown>('/api/customer/try-on/tasks', input, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || !validId(v.task_id) || !status(v.status) || v.is_simulated !== false)
    throw new Error('提交结果无法确认，请查看历史后重试')
  return v.task_id
}
export async function getTryOnTask(id: number): Promise<TryOnTask> {
  if (!validId(id))
    throw new Error('任务编号无效')
  const task = parseTryOnTask(await httpGet<unknown>(`/api/customer/try-on/tasks/${id}`, undefined, undefined, { hideErrorToast: true }))
  if (task.task_id !== id)
    throw new Error('任务编号不匹配')
  return task
}
export async function listTryOnTasks(page: number) {
  if (!validId(page))
    throw new Error('页码无效')
  const v = await httpGet<unknown>('/api/customer/try-on/tasks', { current_page: page, per_page: 20 }, undefined, { hideErrorToast: true })
  if (!record(v) || !Array.isArray(v.data) || v.current_page !== page || v.per_page !== 20 || !validId(v.last_page))
    throw new Error('试穿历史数据格式无效')
  return { data: v.data.map(parseTryOnTask), lastPage: v.last_page }
}
export async function deleteTryOnTask(id: number): Promise<void> {
  if (!validId(id))
    throw new Error('任务编号无效')
  const v = await httpDelete<unknown>(`/api/customer/try-on/tasks/${id}`, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || v.task_id !== id || v.deleted !== true)
    throw new Error('删除结果无法确认，请刷新历史')
}
