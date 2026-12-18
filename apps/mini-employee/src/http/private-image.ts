import type { HttpError } from '@/http/types'
import { useBranchStore } from '@/store/branch'
import { useTokenStore } from '@/store/token'
import { getEnvBaseUrl } from '@/utils'
import { toLoginPage } from '@/utils/toLoginPage'

export interface PrivateImageUpload {
  url: string
  mimeType: string | null
  size: number
  lastModified: number
  visibility: string
}

export interface SubjectPhotoUpload {
  image_url: string
  subject_id: number
  subject_analysis_task_id: number
  status: 'pending' | 'processing' | 'succeeded' | 'failed'
  appearance_gender: 'male' | 'female' | 'unknown' | null
  error_code: string | null
  error_message: string | null
}

interface ApiEnvelope {
  ret?: number
  code?: number
  msg?: string
  message?: string
  data?: unknown
}

const maxImageSize = 10 * 1024 * 1024
const allowedTypes = ['jpeg', 'jpg', 'png', 'webp']

function validAppearanceGender(value: unknown): value is SubjectPhotoUpload['appearance_gender'] {
  return value === null || value === 'male' || value === 'female' || value === 'unknown'
}

function sessionSnapshot() {
  return {
    token: useTokenStore().updateNowTime().validToken,
    branch: useBranchStore().currentBranch?.id,
  }
}

function assertSession(snapshot: ReturnType<typeof sessionSnapshot>) {
  const current = sessionSnapshot()
  if (!snapshot.token || current.token !== snapshot.token || current.branch !== snapshot.branch)
    throw new Error('登录或门店状态已变化，请重试')
}

function apiError(statusCode: number, envelope?: ApiEnvelope): HttpError {
  const code = envelope?.ret ?? envelope?.code
  const auth = statusCode === 401 || code === 401
  if (auth) {
    useTokenStore().clearSession()
    toLoginPage()
  }
  return {
    type: auth ? 'auth' : statusCode >= 400 ? 'http' : 'business',
    code,
    statusCode,
    message: envelope?.msg || envelope?.message || `图片请求失败（${statusCode}）`,
  }
}

function parseEnvelope(data: string): ApiEnvelope | undefined {
  try {
    const parsed: unknown = JSON.parse(data)
    if (typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed))
      return parsed as ApiEnvelope
  }
  catch {
    return undefined
  }
  return undefined
}

function readImageInfo(path: string) {
  return new Promise<UniNamespace.GetImageInfoSuccessData>((resolve, reject) => {
    uni.getImageInfo({
      src: path,
      success: resolve,
      fail: () => reject(new Error('无法读取所选图片，请重新选择')),
    })
  })
}

function readFileSize(path: string) {
  return new Promise<number>((resolve, reject) => {
    uni.getFileInfo({
      filePath: path,
      success: result => resolve(result.size),
      fail: () => reject(new Error('无法读取图片大小，请重新选择')),
    })
  })
}

export function compressImage(path: string): Promise<string> {
  return new Promise((resolve, reject) => {
    try {
      uni.compressImage({
        src: path,
        quality: 80,
        success: (result) => {
          if (typeof result.tempFilePath !== 'string' || !result.tempFilePath)
            reject(new Error('图片压缩失败，请重试'))
          else
            resolve(result.tempFilePath)
        },
        fail: () => reject(new Error('图片压缩失败，请重试')),
      })
    }
    catch {
      reject(new Error('图片压缩失败，请重试'))
    }
  })
}

export async function uploadPrivateImage(path: string): Promise<PrivateImageUpload> {
  const session = sessionSnapshot()
  assertSession(session)
  const [image, size] = await Promise.all([readImageInfo(path), readFileSize(path)])
  let type = image.type?.toLowerCase()
  // #ifdef H5
  if (!type && path.startsWith('blob:')) {
    const blob = await (await fetch(path)).blob()
    type = blob.type.split('/')[1]?.toLowerCase()
  }
  // #endif
  if (!type || !allowedTypes.includes(type))
    throw new Error('图片仅支持 JPG、JPEG、PNG 或 WebP 格式')
  if (!Number.isFinite(size) || size <= 0 || size > maxImageSize)
    throw new Error('图片大小必须大于 0 且不超过 10 MB')
  assertSession(session)

  return new Promise((resolve, reject) => {
    uni.uploadFile({
      url: '/employee/system/upload',
      filePath: path,
      name: 'file',
      success: (response) => {
        try {
          assertSession(session)
          const envelope = parseEnvelope(response.data)
          const code = envelope?.ret ?? envelope?.code
          if (response.statusCode < 200 || response.statusCode >= 300 || (code !== 0 && code !== 200))
            throw apiError(response.statusCode, envelope)
          const data = envelope?.data
          if (typeof data !== 'object' || data === null
            || !('url' in data) || typeof data.url !== 'string' || !isRelativeImagePath(data.url)
            || !('mimeType' in data) || (typeof data.mimeType !== 'string' && data.mimeType !== null)
            || !('size' in data) || typeof data.size !== 'number' || data.size <= 0
            || !('lastModified' in data) || typeof data.lastModified !== 'number'
            || !('visibility' in data) || data.visibility !== 'public') {
            throw new Error('图片上传响应格式无效')
          }
          resolve({ url: data.url, mimeType: typeof data.mimeType === 'string' ? data.mimeType : null, size: data.size, lastModified: data.lastModified, visibility: data.visibility })
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('图片上传失败，请检查网络后重试')),
    })
  })
}

export async function uploadSubjectPhoto(path: string): Promise<SubjectPhotoUpload> {
  const session = sessionSnapshot()
  assertSession(session)
  const [image, size] = await Promise.all([readImageInfo(path), readFileSize(path)])
  let type = image.type?.toLowerCase()
  // #ifdef H5
  if (!type && path.startsWith('blob:')) {
    const blob = await (await fetch(path)).blob()
    type = blob.type.split('/')[1]?.toLowerCase()
  }
  // #endif
  if (!type || !allowedTypes.includes(type))
    throw new Error('图片仅支持 JPG、JPEG、PNG 或 WebP 格式')
  if (!Number.isFinite(size) || size <= 0 || size > maxImageSize)
    throw new Error('图片大小必须大于 0 且不超过 10 MB')
  assertSession(session)

  return new Promise((resolve, reject) => {
    uni.uploadFile({
      url: '/employee/subjects',
      filePath: path,
      name: 'file',
      success: (response) => {
        try {
          assertSession(session)
          const envelope = parseEnvelope(response.data)
          const code = envelope?.ret ?? envelope?.code
          if (response.statusCode < 200 || response.statusCode >= 300 || (code !== 0 && code !== 200))
            throw apiError(response.statusCode, envelope)
          const data = envelope?.data
          if (typeof data !== 'object' || data === null
            || !('image_url' in data) || typeof data.image_url !== 'string'
            || !('subject_id' in data) || !Number.isSafeInteger(data.subject_id) || Number(data.subject_id) <= 0
            || !('subject_analysis_task_id' in data) || !Number.isSafeInteger(data.subject_analysis_task_id) || Number(data.subject_analysis_task_id) <= 0
            || !('status' in data) || !['pending', 'processing', 'succeeded', 'failed'].includes(String(data.status))
            || ('appearance_gender' in data && !validAppearanceGender(data.appearance_gender))
            || !('error_code' in data) || !(data.error_code === null || typeof data.error_code === 'string')
            || !('error_message' in data) || !(data.error_message === null || typeof data.error_message === 'string')) {
            throw new Error('主体照片上传响应格式无效')
          }
          resolve({
            image_url: data.image_url,
            subject_id: Number(data.subject_id),
            subject_analysis_task_id: Number(data.subject_analysis_task_id),
            status: data.status as SubjectPhotoUpload['status'],
            appearance_gender: 'appearance_gender' in data ? data.appearance_gender as SubjectPhotoUpload['appearance_gender'] : null,
            error_code: typeof data.error_code === 'string' ? data.error_code : null,
            error_message: typeof data.error_message === 'string' ? data.error_message : null,
          })
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('人物主体照片上传失败，请检查网络后重试')),
    })
  })
}

export async function retrySubjectPhoto(subjectId: number): Promise<SubjectPhotoUpload> {
  if (!Number.isSafeInteger(subjectId) || subjectId <= 0)
    throw new Error('人物主体编号无效')
  const session = sessionSnapshot()
  assertSession(session)

  return new Promise((resolve, reject) => {
    uni.request({
      url: `/employee/subjects/${subjectId}/retry`,
      method: 'POST',
      success: (response) => {
        try {
          assertSession(session)
          const envelope = parseEnvelope(typeof response.data === 'string' ? response.data : JSON.stringify(response.data))
          const code = envelope?.ret ?? envelope?.code
          if (response.statusCode < 200 || response.statusCode >= 300 || (code !== 0 && code !== 200))
            throw apiError(response.statusCode, envelope)
          const data = envelope?.data
          if (typeof data !== 'object' || data === null
            || !('subject_id' in data) || data.subject_id !== subjectId
            || !('subject_analysis_task_id' in data) || !Number.isSafeInteger(data.subject_analysis_task_id)
            || !('status' in data) || !['pending', 'processing', 'succeeded', 'failed'].includes(String(data.status))
            || ('appearance_gender' in data && !validAppearanceGender(data.appearance_gender))) {
            throw new Error('主体分析重试响应格式无效')
          }

          resolve({
            image_url: 'image_url' in data && typeof data.image_url === 'string' ? data.image_url : '',
            subject_id: subjectId,
            subject_analysis_task_id: Number(data.subject_analysis_task_id),
            status: data.status as SubjectPhotoUpload['status'],
            appearance_gender: 'appearance_gender' in data ? data.appearance_gender as SubjectPhotoUpload['appearance_gender'] : null,
            error_code: 'error_code' in data && typeof data.error_code === 'string' ? data.error_code : null,
            error_message: 'error_message' in data && typeof data.error_message === 'string' ? data.error_message : null,
          })
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('主体分析重试失败，请检查网络后重试')),
    })
  })
}

export async function getSubjectPhoto(subjectId: number): Promise<SubjectPhotoUpload> {
  if (!Number.isSafeInteger(subjectId) || subjectId <= 0)
    throw new Error('人物主体编号无效')
  const session = sessionSnapshot()
  assertSession(session)

  return new Promise((resolve, reject) => {
    uni.request({
      url: `/employee/subjects/${subjectId}`,
      method: 'GET',
      success: (response) => {
        try {
          assertSession(session)
          const envelope = parseEnvelope(typeof response.data === 'string' ? response.data : JSON.stringify(response.data))
          const code = envelope?.ret ?? envelope?.code
          if (response.statusCode < 200 || response.statusCode >= 300 || (code !== 0 && code !== 200))
            throw apiError(response.statusCode, envelope)
          const data = envelope?.data
          if (typeof data !== 'object' || data === null
            || !('subject_id' in data) || data.subject_id !== subjectId
            || !('subject_analysis_task_id' in data) || !Number.isSafeInteger(data.subject_analysis_task_id)
            || !('status' in data) || !['pending', 'processing', 'succeeded', 'failed'].includes(String(data.status))
            || ('appearance_gender' in data && !validAppearanceGender(data.appearance_gender))) {
            throw new Error('主体分析查询响应格式无效')
          }
          resolve({
            image_url: 'image_url' in data && typeof data.image_url === 'string' ? data.image_url : '',
            subject_id: subjectId,
            subject_analysis_task_id: Number(data.subject_analysis_task_id),
            status: data.status as SubjectPhotoUpload['status'],
            appearance_gender: 'appearance_gender' in data ? data.appearance_gender as SubjectPhotoUpload['appearance_gender'] : null,
            error_code: 'error_code' in data && typeof data.error_code === 'string' ? data.error_code : null,
            error_message: 'error_message' in data && typeof data.error_message === 'string' ? data.error_message : null,
          })
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('主体分析查询失败，请检查网络后重试')),
    })
  })
}

function isRelativeImagePath(path: string): boolean {
  return /^[\w-]+(?:\/[\w.-]+)+$/.test(path)
    && path.split('/').every(segment => segment !== '.' && segment !== '..')
}

export async function fetchPrivateImage(fileRef: string): Promise<string> {
  const session = sessionSnapshot()
  assertSession(session)
  if (!isRelativeImagePath(fileRef))
    throw new Error('图片引用格式无效')
  const apiBase = getEnvBaseUrl()
  if (!/^https?:\/\/[^?#]+\/api\/?$/.test(apiBase))
    throw new Error('服务地址配置无效')
  const url = `${apiBase.replace(/\/api\/?$/, '')}/storage/${fileRef}`
  await readImageInfo(url)
  assertSession(session)
  return url
}
