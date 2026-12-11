import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchPrivateImage, uploadPrivateImage } from './private-image'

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

const uniMock = {
  getImageInfo: vi.fn(),
  getFileInfo: vi.fn(),
  uploadFile: vi.fn(),
  request: vi.fn(),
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
  it('上传前校验图片大小，不发送超限文件', async () => {
    uniMock.getFileInfo.mockImplementation(options => options.success({ size: 10 * 1024 * 1024 + 1 }))
    await expect(uploadPrivateImage('/tmp/image.png', 'garment')).rejects.toThrow('10 MB')
    expect(uniMock.uploadFile).not.toHaveBeenCalled()
  })

  it('上传只接受真实文件引用', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 200, data: { file_ref: 'private/ref', mime_type: 'image/png', size: 100 } }),
    }))
    await expect(uploadPrivateImage('/tmp/image.png', 'garment')).resolves.toEqual({
      file_ref: 'private/ref',
      mime_type: 'image/png',
      size: 100,
    })
    expect(uniMock.uploadFile.mock.calls[0][0].formData).toEqual({ purpose: 'garment' })
  })

  it('拒绝后端错误而不伪造上传成功', async () => {
    uniMock.uploadFile.mockImplementation(options => options.success({
      statusCode: 200,
      data: JSON.stringify({ ret: 422, msg: '格式不支持' }),
    }))
    await expect(uploadPrivateImage('/tmp/image.png', 'try_on')).rejects.toMatchObject({ code: 422, message: '格式不支持' })
  })

  it('授权读取图片且不把私有引用作为 URL', async () => {
    uniMock.request.mockImplementation(options => options.success({
      statusCode: 200,
      data: new Uint8Array([1]).buffer,
      header: { 'Content-Type': 'image/png' },
    }))
    await expect(fetchPrivateImage('private/a b')).resolves.toBe('data:image/png;base64,AQ==')
    expect(uniMock.request.mock.calls[0][0].url).toBe('/employee/system/files/preview?file_ref=private%2Fa%20b')
  })

  it('在门店切换后拒绝晚到的私有图片', async () => {
    let response: ((result: object) => void) | undefined
    uniMock.request.mockImplementation(options => response = options.success)
    const pending = fetchPrivateImage('private/ref')
    state.branch = '2'
    response?.({ statusCode: 200, data: new Uint8Array([1]).buffer, header: { 'Content-Type': 'image/png' } })
    await expect(pending).rejects.toThrow('门店状态已变化')
  })

  it('识别 HTTP 200 中的业务鉴权失败', async () => {
    uniMock.request.mockImplementation(options => options.success({
      statusCode: 200,
      data: Uint8Array.from(new TextEncoder().encode(JSON.stringify({ ret: 401, msg: '登录已过期' }))).buffer,
      header: { 'content-type': 'application/json' },
    }))
    await expect(fetchPrivateImage('private/ref')).rejects.toMatchObject({ type: 'auth', code: 401 })
    expect(state.clearSession).toHaveBeenCalledOnce()
    expect(state.toLoginPage).toHaveBeenCalledOnce()
  })
})
