import { beforeEach, describe, expect, it, vi } from 'vitest'
import { compressImage, fetchPrivateImage, getSubjectPhoto, retrySubjectPhoto, uploadPrivateImage, uploadSubjectPhoto } from './private-image'

const state = vi.hoisted(() => ({
  token: 'token',
  branch: '1' as string | undefined,
  clearSession: vi.fn(),
  toLoginPage: vi.fn(),
}))

vi.mock('@/store/token', () => ({
  useTokenStore: () => ({
    updateNowTime: () => ({ validToken: state.token }),
    clearSession: state.clearSession,
  }),
}))
vi.mock('@/store/branch', () => ({
  useBranchStore: () => ({ currentBranch: state.branch ? { id: state.branch } : null }),
}))
vi.mock('@/utils/toLoginPage', () => ({ toLoginPage: state.toLoginPage }))
vi.mock('@/utils', () => ({ getEnvBaseUrl: () => 'https://api.example.com/api' }))

const uniMock = {
  getImageInfo: vi.fn(),
  getFileInfo: vi.fn(),
  uploadFile: vi.fn(),
  request: vi.fn(),
  compressImage: vi.fn(),
  arrayBufferToBase64: vi.fn(() => 'AQ=='),
}

beforeEach(() => {
  vi.stubGlobal('uni', uniMock)
  state.token = 'token'
  state.branch = '1'
  vi.clearAllMocks()
  uniMock.getImageInfo.mockImplementation(options => options.success({ type: 'png' }))
  uniMock.getFileInfo.mockImplementation(options => options.success({ size: 100 }))
})

describe('私有图片', () => {
  it('返回压缩后的图片路径并拒绝压缩失败', async () => {
    uniMock.compressImage.mockImplementation(options => options.success({ tempFilePath: '/tmp/compressed.png' }))
    await expect(compressImage('/tmp/original.png')).resolves.toBe('/tmp/compressed.png')
    uniMock.compressImage.mockImplementation(options => options.fail({ errMsg: 'compress failed' }))
    await expect(compressImage('/tmp/original.png')).rejects.toThrow('图片压缩失败')
  })

  it('解析主体照片外观候选并拒绝非法候选', async () => {
    const subject = { image_url: 'subjects/person.png', subject_id: 12, subject_analysis_task_id: 13, status: 'succeeded', appearance_gender: 'male', error_code: null, error_message: null }
    uniMock.uploadFile.mockImplementation(options => options.success({ statusCode: 200, data: JSON.stringify({ ret: 200, data: subject }) }))
    await expect(uploadSubjectPhoto('/tmp/person.png')).resolves.toEqual(subject)
    uniMock.request.mockImplementation(options => options.success({ statusCode: 200, data: { ret: 200, data: { ...subject, appearance_gender: 'unknown' } } }))
    await expect(retrySubjectPhoto(12)).resolves.toMatchObject({ appearance_gender: 'unknown' })
    await expect(getSubjectPhoto(12)).resolves.toMatchObject({ subject_id: 12, status: 'succeeded', appearance_gender: 'unknown' })
    uniMock.uploadFile.mockImplementation(options => options.success({ statusCode: 200, data: JSON.stringify({ ret: 200, data: { ...subject, appearance_gender: 'invalid' } }) }))
    await expect(uploadSubjectPhoto('/tmp/person.png')).rejects.toThrow('响应格式无效')
  })
  it('上传前校验图片大小，不发送超限文件', async () => {
    uniMock.getFileInfo.mockImplementation(options => options.success({ size: 10 * 1024 * 1024 + 1 }))
    await expect(uploadPrivateImage('/tmp/image.png')).rejects.toThrow('10 MB')
    expect(uniMock.uploadFile).not.toHaveBeenCalled()
  })

  it('上传只接受真实文件引用', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 200, data: { url: '20261212/image.png', mimeType: 'image/png', size: 100, lastModified: 1, visibility: 'public' } }),
    }))
    await expect(uploadPrivateImage('/tmp/image.png')).resolves.toEqual({
      url: '20261212/image.png',
      mimeType: 'image/png',
      size: 100,
      lastModified: 1,
      visibility: 'public',
    })
    expect(uniMock.uploadFile.mock.calls[0][0].url).toBe('/employee/system/upload')
  })

  it('拒绝非 public 磁盘的上传结果', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 200, data: { url: '20261212/image.png', mimeType: 'image/png', size: 100, lastModified: 1, visibility: 'private' } }),
    }))

    await expect(uploadPrivateImage('/tmp/image.png')).rejects.toThrow('响应格式无效')
  })

  it('拒绝后端错误而不伪造上传成功', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 422, msg: '格式不支持' }),
    }))
    await expect(uploadPrivateImage('/tmp/image.png')).rejects.toMatchObject({ code: 422, message: '格式不支持' })
  })

  it('从 API 同域的公开存储读取相对图片路径', async () => {
    await expect(fetchPrivateImage('20261212/a.png')).resolves.toBe('https://api.example.com/storage/20261212/a.png')
    expect(uniMock.getImageInfo.mock.calls[0][0].src).toBe('https://api.example.com/storage/20261212/a.png')
    expect(uniMock.request).not.toHaveBeenCalled()
  })

  it('在门店切换后拒绝晚到的图片', async () => {
    let response: ((result: object) => void) | undefined
    uniMock.getImageInfo.mockImplementation(options => response = options.success)
    const pending = fetchPrivateImage('20261212/ref.png')
    state.branch = '2'
    response?.({ type: 'png' })
    await expect(pending).rejects.toThrow('门店状态已变化')
  })

  it('识别上传响应中的业务鉴权失败', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 401, msg: '登录已过期' }),
    }))
    await expect(uploadPrivateImage('/tmp/image.png')).rejects.toMatchObject({ type: 'auth', code: 401 })
    expect(state.clearSession).toHaveBeenCalledOnce()
    expect(state.toLoginPage).toHaveBeenCalledOnce()
  })

  it('拒绝绝对地址和目录穿越路径', async () => {
    await expect(fetchPrivateImage('https://example.com/image.png')).rejects.toThrow('图片引用格式无效')
    await expect(fetchPrivateImage('20261212/../image.png')).rejects.toThrow('图片引用格式无效')
  })
})
