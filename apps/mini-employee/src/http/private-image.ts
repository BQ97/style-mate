import type { HttpError } from '@/http/types'
import { useBranchStore } from '@/store/branch'
import { useTokenStore } from '@/store/token'
import { toLoginPage } from '@/utils/toLoginPage'

export type ImagePurpose = 'avatar' | 'garment' | 'try_on'

export interface PrivateImageUpload {
  file_ref: string
  mime_type: string
  size: number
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

export async function uploadPrivateImage(path: string, purpose: ImagePurpose): Promise<PrivateImageUpload> {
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
      url: '/employee/system/files',
      filePath: path,
      name: 'file',
      formData: { purpose },
      success: (response) => {
        try {
          assertSession(session)
          const envelope = parseEnvelope(response.data)
          const code = envelope?.ret ?? envelope?.code
          if (response.statusCode < 200 || response.statusCode >= 300 || (code !== 0 && code !== 200))
            throw apiError(response.statusCode, envelope)
          const data = envelope?.data
          if (typeof data !== 'object' || data === null
            || !('file_ref' in data) || typeof data.file_ref !== 'string' || !data.file_ref
            || !('mime_type' in data) || typeof data.mime_type !== 'string'
            || !('size' in data) || typeof data.size !== 'number' || data.size <= 0) {
            throw new Error('图片上传响应格式无效')
          }
          resolve({ file_ref: data.file_ref, mime_type: data.mime_type, size: data.size })
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('图片上传失败，请检查网络后重试')),
    })
  })
}

export function fetchPrivateImage(fileRef: string): Promise<string> {
  const session = sessionSnapshot()
  assertSession(session)
  if (!fileRef)
    throw new Error('图片引用不能为空')

  return new Promise((resolve, reject) => {
    uni.request({
      url: `/employee/system/files/preview?file_ref=${encodeURIComponent(fileRef)}`,
      method: 'GET',
      responseType: 'arraybuffer',
      header: { 'Cache-Control': 'no-store' },
      success: (response) => {
        try {
          assertSession(session)
          const headers = response.header as Record<string, string>
          const contentType = Object.entries(headers).find(([key]) => key.toLowerCase() === 'content-type')?.[1]?.split(';')[0].trim().toLowerCase()
          if (response.statusCode < 200 || response.statusCode >= 300)
            throw apiError(response.statusCode)
          if (!(response.data instanceof ArrayBuffer))
            throw new Error('图片响应格式无效')
          if (contentType === 'application/json') {
            const bytes = new Uint8Array(response.data)
            const encoded = Array.from(bytes, byte => `%${byte.toString(16).padStart(2, '0')}`).join('')
            throw apiError(response.statusCode, parseEnvelope(decodeURIComponent(encoded)))
          }
          if (!['image/jpeg', 'image/png', 'image/webp'].includes(contentType || ''))
            throw new Error('图片响应格式无效')
          resolve(`data:${contentType};base64,${uni.arrayBufferToBase64(response.data)}`)
        }
        catch (error) {
          reject(error)
        }
      },
      fail: () => reject(new Error('图片加载失败，请检查网络后重试')),
    })
  })
}
