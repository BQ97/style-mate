export interface CustomerImageUpload {
  url: string
  mimeType: string
  size: number
  lastModified: number
  visibility: 'public'
}

export const MAX_IMAGE_SIZE = 10 * 1024 * 1024
export const IMAGE_PRIVACY_NOTICE = '图片保存在公开存储中，持有图片直链的人无需登录即可访问，请谨慎上传本人照片。'

export function isPublicImagePath(path: unknown): path is string {
  return typeof path === 'string'
    && path.length > 0
    && path.split('/').every(segment =>
      segment !== '.' && segment !== '..' && /^[\w.-]+$/.test(segment),
    )
}

/** base is the explicitly configured public-disk URL, for example https://example.com/storage. */
export function publicImageUrl(base: string, path: unknown): string {
  if (!isPublicImagePath(path))
    throw new Error('图片路径无效')
  const match = base.match(/^https?:\/\/([a-z0-9.-]+)(?::(\d{1,5}))?(?:\/[\w-]+)*\/?$/i)
  if (!match || match[1].split('.').some(label => !label || !/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/i.test(label))
    || (match[2] !== undefined && (Number(match[2]) < 1 || Number(match[2]) > 65535))) {
    throw new Error('公开图片地址配置无效')
  }
  return `${base.replace(/\/$/, '')}/${path}`
}

export function parseCustomerImageUpload(status: number, body: string): CustomerImageUpload {
  if (status === 401)
    throw new Error('登录已失效，请重新登录后重试')
  let envelope: unknown
  try {
    envelope = JSON.parse(body)
  }
  catch {
    throw new Error('图片上传响应格式无效')
  }
  if (!envelope || typeof envelope !== 'object' || Array.isArray(envelope))
    throw new Error('图片上传响应格式无效')
  const result = envelope as Record<string, unknown>
  if (result.ret === 401)
    throw new Error('登录已失效，请重新登录后重试')
  if (!Number.isInteger(status) || status < 200 || status >= 300 || result.ret !== 200)
    throw new Error('图片上传失败，请重试')
  const data = result.data
  if (!data || typeof data !== 'object' || Array.isArray(data))
    throw new Error('图片上传响应格式无效')
  const image = data as Record<string, unknown>
  if (!isPublicImagePath(image.url)
    || typeof image.mimeType !== 'string' || !['image/jpeg', 'image/png', 'image/webp'].includes(image.mimeType)
    || typeof image.size !== 'number' || !Number.isSafeInteger(image.size) || image.size <= 0 || image.size > MAX_IMAGE_SIZE
    || typeof image.lastModified !== 'number' || !Number.isSafeInteger(image.lastModified) || image.lastModified < 0
    || image.visibility !== 'public') {
    throw new Error('图片上传响应格式无效')
  }
  return {
    url: image.url,
    mimeType: image.mimeType,
    size: image.size,
    lastModified: image.lastModified,
    visibility: image.visibility,
  }
}
