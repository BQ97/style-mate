import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createCustomerImageUpload } from './useCustomerImage'

interface Options { success: (value: never) => void, fail: () => void }
const mocks = vi.hoisted(() => ({ choose: vi.fn(), info: vi.fn(), upload: vi.fn(), abort: vi.fn(), progress: vi.fn() }))
let chooseOptions: Options
let infoOptions: Options
let uploadOptions: Options

beforeEach(() => {
  vi.stubGlobal('uni', {
    chooseMedia: mocks.choose.mockImplementation((options: Options) => { chooseOptions = options }),
    getImageInfo: mocks.info.mockImplementation((options: Options) => { infoOptions = options }),
    uploadFile: mocks.upload.mockImplementation((options: Options) => {
      uploadOptions = options
      return { abort: mocks.abort, onProgressUpdate: mocks.progress }
    }),
  })
})

function chooseFile(path = 'http://tmp/example.png', size = 100) {
  chooseOptions.success({ tempFiles: [{ tempFilePath: path, size }] } as never)
}

function completeUpload(body = JSON.stringify({ ret: 200, data: { url: '20261213/a.png', mimeType: 'image/png', size: 100, lastModified: 1, visibility: 'public' } })) {
  uploadOptions.success({ statusCode: 200, data: body } as never)
}

describe('customer image upload', () => {
  it('selects, validates and uploads exactly once; only a validated response is saved', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    chooseFile()
    image.upload()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    expect(mocks.upload).toHaveBeenCalledOnce()
    expect(mocks.upload.mock.calls[0][0]).toMatchObject({ url: '/api/customer/system/upload', name: 'file', filePath: 'http://tmp/example.png' })
    mocks.progress.mock.calls[0][0]({ progress: 40 })
    expect(image.state.progress).toBe(40)
    completeUpload()
    expect(image.state).toMatchObject({ status: 'succeeded', imagePath: '20261213/a.png', progress: 100 })
    image.dispose()
  })

  it('preserves failures and permits retry without treating a bad response as saved', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeUpload(JSON.stringify({ ret: 200, data: { url: 'https://evil' } }))
    expect(image.state).toMatchObject({ status: 'failed', imagePath: '' })
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeUpload()
    expect(image.state.status).toBe('succeeded')
    image.dispose()
  })

  it('rejects invalid size or mismatched format before uploading', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    chooseFile('http://tmp/a.png', 10 * 1024 * 1024 + 1)
    expect(image.state.status).toBe('failed')
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'webp' } as never)
    expect(image.state.status).toBe('failed')
    expect(mocks.upload).not.toHaveBeenCalled()
    image.dispose()
  })

  it('cancels stale work and clears preview immediately on session switch', () => {
    const session = ref('first')
    const image = createCustomerImageUpload(() => session.value)
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    image.cancel()
    expect(mocks.abort).toHaveBeenCalledOnce()
    completeUpload()
    expect(image.state).toMatchObject({ status: 'cancelled', imagePath: '' })
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    session.value = 'second'
    completeUpload()
    expect(image.state).toMatchObject({ status: 'empty', localPath: '', imagePath: '' })
    image.dispose()
  })

  it('does not upload without a valid session and retains auth failures', () => {
    const session = ref('')
    const image = createCustomerImageUpload(() => session.value)
    image.choose()
    expect(image.state).toMatchObject({ status: 'failed', error: '请先登录' })
    expect(mocks.choose).not.toHaveBeenCalled()
    session.value = 'first'
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    uploadOptions.success({ statusCode: 401, data: '' } as never)
    expect(image.state).toMatchObject({ status: 'failed', imagePath: '', error: '登录已失效，请重新登录后重试' })
    image.dispose()
  })
})
