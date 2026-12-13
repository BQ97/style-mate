import { httpDelete, httpGet, httpPost } from '@/http/http'

export type TryOnStatus = 'pending' | 'processing' | 'succeeded' | 'failed'

export interface TryOnTask {
  task_id: number
  status: TryOnStatus
  is_simulated: false
  outfit_id: number | null
  result: { image_ref: string } | null
  error_code: string | null
  error_message: string | null
}

export type TryOnInput = { person_image_ref: string } & (
  | { outfit_id: number, garment_ids?: never }
  | { garment_ids: number[], outfit_id?: never }
)

export interface TryOnPage {
  current_page: number
  last_page: number
  data: TryOnTask[]
}

function isId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

export function parseTryOnTask(value: unknown): TryOnTask {
  if (!value || typeof value !== 'object')
    throw new Error('试穿任务响应格式无效')
  const task = value as Record<string, unknown>
  const result = task.result
  if (!isId(task.task_id) || task.is_simulated !== false
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(task.status))
    || !(task.outfit_id === null || isId(task.outfit_id))
    || !(result === null || (typeof result === 'object' && result !== null
      && 'image_ref' in result && typeof result.image_ref === 'string' && result.image_ref.length > 0))
    || (task.status === 'succeeded' && result === null)
    || !(task.error_code === null || typeof task.error_code === 'string')
    || !(task.error_message === null || typeof task.error_message === 'string')) {
    throw new Error('试穿任务响应格式无效')
  }
  return {
    task_id: task.task_id,
    status: task.status as TryOnStatus,
    is_simulated: false,
    outfit_id: task.outfit_id as number | null,
    result: result as { image_ref: string } | null,
    error_code: task.error_code as string | null,
    error_message: task.error_message as string | null,
  }
}

export async function createTryOnTask(input: TryOnInput): Promise<number> {
  const value = await httpPost<unknown>('/employee/try-on/tasks', input)
  if (!value || typeof value !== 'object')
    throw new Error('试穿任务创建响应格式无效')
  const task = value as Record<string, unknown>
  if (!isId(task.task_id) || task.is_simulated !== false
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(task.status))) {
    throw new Error('试穿任务创建响应格式无效')
  }
  return task.task_id
}

export async function listTryOnTasks(page: number): Promise<TryOnPage> {
  const value = await httpGet<unknown>('/employee/try-on/tasks', { current_page: page, per_page: 20 })
  if (!value || typeof value !== 'object')
    throw new Error('试穿历史响应格式无效')
  const result = value as Record<string, unknown>
  if (!isId(result.current_page) || !isId(result.last_page) || !Array.isArray(result.data))
    throw new Error('试穿历史响应格式无效')
  return { current_page: result.current_page, last_page: result.last_page, data: result.data.map(parseTryOnTask) }
}

export async function getTryOnTask(id: number): Promise<TryOnTask> {
  const task = parseTryOnTask(await httpGet<unknown>(`/employee/try-on/tasks/${id}`))
  if (task.task_id !== id)
    throw new Error('试穿任务编号不匹配')
  return task
}

export async function deleteTryOnTask(id: number): Promise<void> {
  const result = await httpDelete<unknown>(`/employee/try-on/tasks/${id}`)
  if (!result || typeof result !== 'object'
    || (result as Record<string, unknown>).task_id !== id
    || (result as Record<string, unknown>).deleted !== true) {
    throw new Error('试穿任务删除响应格式无效，请刷新历史')
  }
}
