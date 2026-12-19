import { httpDelete, httpGet, httpPost } from '@/http/http'

export type TryOnStatus = 'pending' | 'processing' | 'succeeded' | 'failed'

export interface TryOnTask {
  task_id: number
  status: TryOnStatus
  is_simulated: false
  subject_id: number | null
  binding_status: 'bound' | 'replacement_pending' | 'dismissed' | 'none' | 'not_applicable'
  outfit_id: number | null
  outfit?: { id: number, title: string | null, status: string } | null
  result: { image_ref: string } | null
  error_code: string | null
  error_message: string | null
}

export type TryOnInput = { subject_id: number } & (
  | { outfit_id: number, garment_ids?: never }
  | { garment_ids: number[], outfit_id?: never }
)

export interface TryOnPage {
  data: TryOnTask[]
  lastPage: number
}

function isId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

function isRelativeImagePath(value: unknown): value is string {
  return typeof value === 'string'
    && value.length > 0
    && value.split('/').every(segment => segment !== '.' && segment !== '..' && /^[\w.-]+$/.test(segment))
}

export function validateTryOnInput(input: TryOnInput): void {
  if (!isId(input.subject_id))
    throw new Error('请先上传并完成本人照片主体分析')
  const outfit = input.outfit_id !== undefined
  const garments = input.garment_ids !== undefined
  if (outfit === garments)
    throw new Error('请选择方案或衣物，不能同时选择')
  if (outfit && !isId(input.outfit_id))
    throw new Error('方案编号无效')
  if (garments && (!Array.isArray(input.garment_ids) || input.garment_ids.length < 1 || input.garment_ids.length > 4
    || !input.garment_ids.every(isId) || new Set(input.garment_ids).size !== input.garment_ids.length)) {
    throw new Error('请选择 1–4 件不同的衣物')
  }
}

export function parseTryOnTask(value: unknown): TryOnTask {
  if (!value || typeof value !== 'object')
    throw new Error('试穿任务响应格式无效')
  const task = value as Record<string, unknown>
  const result = task.result
  const outfit = task.outfit
  if (!isId(task.task_id) || task.is_simulated !== false
    || !['pending', 'processing', 'succeeded', 'failed'].includes(String(task.status))
    || !(task.subject_id === null || task.subject_id === undefined || isId(task.subject_id))
    || (task.binding_status !== undefined && !['bound', 'replacement_pending', 'dismissed', 'none', 'not_applicable'].includes(String(task.binding_status)))
    || !(task.outfit_id === null || isId(task.outfit_id))
    || !(outfit === null || outfit === undefined || (typeof outfit === 'object' && outfit !== null))
    || !(result === null || (typeof result === 'object' && result !== null
      && 'image_ref' in result && isRelativeImagePath(result.image_ref)))
    || (task.status === 'succeeded' && result === null)
    || !(task.error_code === null || typeof task.error_code === 'string')
    || !(task.error_message === null || typeof task.error_message === 'string')) {
    throw new Error('试穿任务响应格式无效')
  }
  return {
    task_id: task.task_id,
    status: task.status as TryOnStatus,
    is_simulated: false,
    subject_id: (task.subject_id ?? null) as number | null,
    binding_status: (task.binding_status ?? 'not_applicable') as TryOnTask['binding_status'],
    outfit_id: task.outfit_id as number | null,
    outfit: (outfit ?? null) as TryOnTask['outfit'],
    result: result as { image_ref: string } | null,
    error_code: task.error_code as string | null,
    error_message: task.error_message as string | null,
  }
}

export async function createTryOnTask(input: TryOnInput): Promise<number> {
  validateTryOnInput(input)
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

export async function listTryOnTasks(page: number, outfitId?: number): Promise<TryOnPage> {
  if (!isId(page))
    throw new Error('页码无效')
  if (outfitId !== undefined && !isId(outfitId))
    throw new Error('方案编号无效')
  const value = await httpGet<unknown>('/employee/try-on/tasks', {
    current_page: page,
    per_page: 20,
    ...(outfitId === undefined ? {} : { outfit_id: outfitId }),
  })
  if (!value || typeof value !== 'object')
    throw new Error('试穿历史响应格式无效')
  const result = value as Record<string, unknown>
  if (!isId(result.current_page) || !isId(result.last_page) || !Array.isArray(result.data))
    throw new Error('试穿历史响应格式无效')
  return { data: result.data.map(parseTryOnTask), lastPage: result.last_page }
}

export async function getTryOnTask(id: number, outfitId?: number): Promise<TryOnTask> {
  if (!isId(id))
    throw new Error('任务编号无效')
  if (outfitId !== undefined && !isId(outfitId))
    throw new Error('方案编号无效')
  const task = parseTryOnTask(await httpGet<unknown>(`/employee/try-on/tasks/${id}`))
  if (task.task_id !== id || (outfitId !== undefined && task.outfit_id !== outfitId))
    throw new Error('试穿任务编号不匹配')
  return task
}

export async function deleteTryOnTask(id: number): Promise<void> {
  if (!isId(id))
    throw new Error('任务编号无效')
  const result = await httpDelete<unknown>(`/employee/try-on/tasks/${id}`)
  if (!result || typeof result !== 'object'
    || (result as Record<string, unknown>).task_id !== id
    || (result as Record<string, unknown>).deleted !== true) {
    throw new Error('试穿任务删除响应格式无效，请刷新历史')
  }
}
