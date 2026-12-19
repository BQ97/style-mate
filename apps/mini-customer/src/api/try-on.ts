import { isPublicImagePath } from '@/api/customer-image'
import { httpDelete, httpGet, httpPost } from '@/http/http'

export type TryOnStatus = 'pending' | 'processing' | 'succeeded' | 'failed'
export interface TryOnTask {
  task_id: number
  status: TryOnStatus
  subject_id: number | null
  binding_status: 'bound' | 'replacement_pending' | 'dismissed' | 'none' | 'not_applicable'
  outfit_id: number | null
  result: { image_ref: string } | null
  error_code: string | null
  error_message: string | null
}
export type TryOnInput = { subject_id: number, apply_as_default_subject?: boolean } & (
  { outfit_id: number, garment_ids?: never } | { garment_ids: number[], outfit_id?: never }
)

export interface CustomerSubject {
  subject_id: number
  subject_analysis_task_id: number | null
  image_url: string
  status: 'pending' | 'processing' | 'succeeded' | 'failed'
  appearance_gender: 'male' | 'female' | 'unknown' | null
  error_code: string | null
  error_message: string | null
}

export interface DefaultCustomerSubject {
  subject_id: number | null
  status: 'none' | 'succeeded'
  image_url: string | null
}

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

function parseSubject(v: unknown): CustomerSubject {
  if (!record(v) || !validId(v.subject_id)
    || (v.subject_analysis_task_id !== null && !validId(v.subject_analysis_task_id))
    || !isPublicImagePath(v.image_url)
    || !status(v.status)
    || (v.appearance_gender !== undefined && v.appearance_gender !== null && v.appearance_gender !== 'male' && v.appearance_gender !== 'female' && v.appearance_gender !== 'unknown')
    || !nullable(v.error_code) || !nullable(v.error_message)) {
    throw new Error('人物主体分析结果格式无效')
  }
  return {
    subject_id: v.subject_id,
    subject_analysis_task_id: v.subject_analysis_task_id as number | null,
    image_url: v.image_url,
    status: v.status,
    appearance_gender: (v.appearance_gender ?? null) as CustomerSubject['appearance_gender'],
    error_code: v.error_code,
    error_message: v.error_message,
  }
}

export async function uploadCustomerSubject(filePath: string, applyAsDefaultSubject = false): Promise<CustomerSubject> {
  if (typeof filePath !== 'string' || !filePath)
    throw new Error('请先选择本人照片')
  return await new Promise((resolve, reject) => {
    uni.uploadFile({
      url: '/customer/subjects',
      filePath,
      name: 'file',
      formData: applyAsDefaultSubject ? { apply_as_default_subject: 'true' } : undefined,
      success(response) {
        try {
          const envelope = JSON.parse(response.data) as unknown
          if (!record(envelope) || !Number.isInteger(response.statusCode) || response.statusCode < 200 || response.statusCode >= 300 || envelope.ret !== 200
            || !record(envelope.data)) {
            const message = envelope && record(envelope) && typeof envelope.msg === 'string'
              ? envelope.msg
              : '本人照片上传或主体分析失败'
            reject(new Error(message))
            return
          }
          resolve(parseSubject(envelope.data))
        }
        catch (error) {
          reject(error instanceof Error ? error : new Error('本人照片上传或主体分析失败'))
        }
      },
      fail() {
        reject(new Error('本人照片上传失败，请检查网络后重试'))
      },
    })
  })
}

export async function retryCustomerSubject(subjectId: number): Promise<CustomerSubject> {
  if (!validId(subjectId))
    throw new Error('人物主体编号无效')
  const v = await httpPost<unknown>(`/customer/subjects/${subjectId}/retry`, {}, undefined, undefined, { hideErrorToast: true })
  if (!record(v))
    throw new Error('主体重试结果格式无效')
  return parseSubject(v)
}

export async function getCustomerSubject(subjectId: number): Promise<CustomerSubject> {
  if (!validId(subjectId))
    throw new Error('人物主体编号无效')
  const v = await httpGet<unknown>(`/customer/subjects/${subjectId}`, undefined, undefined, { hideErrorToast: true })
  if (!record(v))
    throw new Error('主体分析结果格式无效')
  return parseSubject(v)
}

export async function getDefaultCustomerSubject(): Promise<DefaultCustomerSubject> {
  const v = await httpGet<unknown>('/customer/subjects/default', undefined, undefined, { hideErrorToast: true })
  if (!record(v))
    throw new Error('默认主体数据格式无效')
  if ((v.subject_id !== null && !validId(v.subject_id))
    || (v.status !== 'none' && v.status !== 'succeeded')
    || (v.image_url !== null && !isPublicImagePath(v.image_url))) {
    throw new Error('默认主体数据格式无效')
  }
  return {
    subject_id: v.subject_id as number | null,
    status: v.status as 'none' | 'succeeded',
    image_url: v.image_url as string | null,
  }
}

export async function setDefaultCustomerSubject(subjectId: number, expectedDefaultSubjectId: number | null): Promise<DefaultCustomerSubject> {
  if (!validId(subjectId))
    throw new Error('人物主体编号无效')
  if (expectedDefaultSubjectId !== null && !validId(expectedDefaultSubjectId))
    throw new Error('原默认主体编号无效')
  const v = await httpPost<unknown>(`/customer/subjects/${subjectId}/default`, { expected_default_subject_id: expectedDefaultSubjectId }, undefined, undefined, { hideErrorToast: true })
  if (!record(v))
    throw new Error('更换默认主体结果格式无效')
  if (!validId(v.subject_id) || v.status !== 'succeeded' || !isPublicImagePath(v.image_url))
    throw new Error('更换默认主体结果格式无效')
  return { subject_id: v.subject_id, status: 'succeeded', image_url: v.image_url }
}

export async function setProfileDefaultCustomerSubject(subjectId: number, expectedDefaultSubjectId: number | null): Promise<DefaultCustomerSubject> {
  if (!validId(subjectId))
    throw new Error('人物主体编号无效')
  if (expectedDefaultSubjectId !== null && !validId(expectedDefaultSubjectId))
    throw new Error('原默认主体编号无效')
  const v = await httpPost<unknown>(`/customer/subjects/${subjectId}/profile-default`, { expected_default_subject_id: expectedDefaultSubjectId }, undefined, undefined, { hideErrorToast: true })
  if (!record(v))
    throw new Error('更换个人资料照片结果格式无效')
  if (!validId(v.subject_id) || v.status !== 'succeeded' || !isPublicImagePath(v.image_url))
    throw new Error('更换个人资料照片结果格式无效')
  return { subject_id: v.subject_id, status: 'succeeded', image_url: v.image_url }
}
function status(v: unknown): v is TryOnStatus {
  return v === 'pending' || v === 'processing' || v === 'succeeded' || v === 'failed'
}
function nullable(v: unknown): v is string | null {
  return v === null || typeof v === 'string'
}
export function validateTryOnInput(input: TryOnInput): void {
  if (!validId(input.subject_id))
    throw new Error('请先上传并完成本人照片主体分析')
  if (input.apply_as_default_subject !== undefined && typeof input.apply_as_default_subject !== 'boolean')
    throw new Error('应用为默认主体选项格式无效')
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
    || !(v.subject_id === null || validId(v.subject_id))
    || !['bound', 'replacement_pending', 'dismissed', 'none', 'not_applicable'].includes(v.binding_status as string)
    || !(v.outfit_id === null || validId(v.outfit_id)) || !nullable(v.error_code) || !nullable(v.error_message)
    || (v.status === 'succeeded'
      ? !record(v.result) || !isPublicImagePath(v.result.image_ref)
      : v.result !== null)) {
    throw new Error('试穿任务数据格式无效')
  }
  return {
    task_id: v.task_id,
    status: v.status,
    subject_id: v.subject_id as number | null,
    binding_status: v.binding_status as TryOnTask['binding_status'],
    outfit_id: v.outfit_id as number | null,
    result: v.status === 'succeeded' ? { image_ref: (v.result as { image_ref: string }).image_ref } : null,
    error_code: v.error_code,
    error_message: v.error_message,
  }
}
export async function createTryOnTask(input: TryOnInput): Promise<number> {
  validateTryOnInput(input)
  const v = await httpPost<unknown>('/customer/try-on/tasks', input, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || !validId(v.task_id) || !status(v.status) || v.is_simulated !== false)
    throw new Error('提交结果无法确认，请查看历史后重试')
  return v.task_id
}
export async function getTryOnTask(id: number, outfitId?: number): Promise<TryOnTask> {
  if (!validId(id))
    throw new Error('任务编号无效')
  if (outfitId !== undefined && !validId(outfitId))
    throw new Error('方案编号无效')
  const task = parseTryOnTask(await httpGet<unknown>(`/customer/try-on/tasks/${id}`, undefined, undefined, { hideErrorToast: true }))
  if (task.task_id !== id || (outfitId !== undefined && task.outfit_id !== outfitId))
    throw new Error('任务编号不匹配')
  return task
}
export async function dismissTryOnBinding(id: number): Promise<void> {
  if (!validId(id))
    throw new Error('任务编号无效')
  const v = await httpPost<unknown>(`/customer/try-on/tasks/${id}/dismiss-binding`, {}, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || v.task_id !== id || v.binding_status !== 'dismissed')
    throw new Error('换绑状态保存失败，请刷新任务')
}
export async function listTryOnTasks(page: number, outfitId?: number) {
  if (!validId(page))
    throw new Error('页码无效')
  if (outfitId !== undefined && !validId(outfitId))
    throw new Error('方案编号无效')
  const v = await httpGet<unknown>('/customer/try-on/tasks', {
    current_page: page,
    per_page: 20,
    ...(outfitId === undefined ? {} : { outfit_id: outfitId }),
  }, undefined, { hideErrorToast: true })
  if (!record(v) || !Array.isArray(v.data) || v.current_page !== page || v.per_page !== 20 || !validId(v.last_page))
    throw new Error('试穿历史数据格式无效')
  return { data: v.data.map(parseTryOnTask), lastPage: v.last_page }
}
export async function deleteTryOnTask(id: number): Promise<void> {
  if (!validId(id))
    throw new Error('任务编号无效')
  const v = await httpDelete<unknown>(`/customer/try-on/tasks/${id}`, undefined, undefined, { hideErrorToast: true })
  if (!record(v) || v.task_id !== id || v.deleted !== true)
    throw new Error('删除结果无法确认，请刷新历史')
}
