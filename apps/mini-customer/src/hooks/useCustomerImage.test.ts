import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createCustomerImageUpload } from './useCustomerImage'

interface Options { success: (value: never) => void, fail: () => void, sizeType?: string[] }
interface CompressOptions { success: (value: { tempFilePath: string }) => void, fail: () => void }
const mocks = vi.hoisted(() => ({ choose: vi.fn(), info: vi.fn(), compress: vi.fn(), upload: vi.fn(), abort: vi.fn(), progress: vi.fn() }))
let chooseOptions: Options
let infoOptions: Options
let compressOptions: CompressOptions
let uploadOptions: Options

beforeEach(() => {
  vi.stubGlobal('uni', {
    chooseMedia: mocks.choose.mockImplementation((options: Options) => { chooseOptions = options }),
    getImageInfo: mocks.info.mockImplementation((options: Options) => { infoOptions = options }),
    compressImage: mocks.compress.mockImplementation((options: CompressOptions) => { compressOptions = options }),
    uploadFile: mocks.upload.mockImplementation((options: Options) => {
      uploadOptions = options
      return { abort: mocks.abort, onProgressUpdate: mocks.progress }
    }),
  })
})

function chooseFile(path = 'http://tmp/example.png', size = 100) {
  chooseOptions.success({ tempFiles: [{ tempFilePath: path, size }] } as never)
}

function completeUpload(body = JSON.stringify({ ret: 200, data: { task_id: 7, status: 'pending', is_simulated: false, image_url: 'garments/20261213/a.png' } })) {
  uploadOptions.success({ statusCode: 200, data: body } as never)
}
function completeCompression(path = 'http://tmp/compressed.png') {
  compressOptions.success({ tempFilePath: path })
}

describe('customer image upload', () => {
  it('selects, validates and uploads exactly once; only a validated response is saved', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    expect(chooseOptions.sizeType).toEqual(['compressed'])
    chooseFile()
    image.upload()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeCompression()
    expect(mocks.upload).toHaveBeenCalledOnce()
    expect(mocks.upload.mock.calls[0][0]).toMatchObject({ url: '/customer/wardrobe/recognition-tasks', name: 'file', filePath: 'http://tmp/compressed.png' })
    mocks.progress.mock.calls[0][0]({ progress: 40 })
    expect(image.state.progress).toBe(40)
    completeUpload()
    expect(image.state).toMatchObject({ status: 'succeeded', imagePath: 'garments/20261213/a.png', recognitionTask: { task_id: 7, status: 'pending' }, progress: 100 })
    image.dispose()
  })

  it('preserves failures and permits retry without treating a bad response as saved', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeCompression()
    completeUpload(JSON.stringify({ ret: 200, data: { task_id: 7, status: 'pending', is_simulated: false, image_url: 'https://evil' } }))
    expect(image.state).toMatchObject({ status: 'failed', imagePath: '' })
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeCompression()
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
    completeCompression()
    image.cancel()
    expect(mocks.abort).toHaveBeenCalledOnce()
    completeUpload()
    expect(image.state).toMatchObject({ status: 'cancelled', imagePath: '' })
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    completeCompression()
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
    completeCompression()
    uploadOptions.success({ statusCode: 401, data: '' } as never)
    expect(image.state).toMatchObject({ status: 'failed', imagePath: '', error: '登录已失效，请重新登录后重试' })
    image.dispose()
  })

  it('reports compression failure without uploading the original image', () => {
    const image = createCustomerImageUpload(() => 'session')
    image.choose()
    chooseFile()
    image.upload()
    infoOptions.success({ type: 'png' } as never)
    compressOptions.fail()
    expect(image.state).toMatchObject({ status: 'failed', error: '图片压缩失败，请重试', imagePath: '' })
    expect(mocks.upload).not.toHaveBeenCalled()
    image.dispose()
  })
})
