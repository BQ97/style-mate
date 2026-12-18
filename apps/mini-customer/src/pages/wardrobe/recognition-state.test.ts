import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { reactive } from 'vue'
import { createRecognitionTask, getRecognitionTask } from '@/api/recognition'
import { createRecognitionState, ensureRecognitionSessionCleanup } from './recognition-state'

vi.mock('@/api/recognition', () => ({ createRecognitionTask: vi.fn(), getRecognitionTask: vi.fn() }))
const identity = { token: 'token', owner: 1 }
const result = {
  attributes: {
    category: 'tops',
    category_id: 1,
    category_label: '上衣',
    subcategory: null,
    subcategory_id: null,
    subcategory_label: null,
    color: 'black',
    color_id: 2,
    color_label: '黑色',
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    gender: null,
    top_role: null,
    seasons: ['spring'],
    season_ids: [3],
    season_labels: ['春季'],
    occasions: [],
    occasion_ids: [],
    occasion_labels: [],
  },
  confidence: { category: 0.9, subcategory: 0.8, color: 0.8, secondary_color: 0.8, pattern: 0.8, gender: 0.8, top_role: 0.8, seasons: 0.8, occasions: 0.8 },
  needs_review: false,
}
function task(status: 'pending' | 'processing' | 'succeeded' | 'failed') {
  return {
    task_id: 7,
    status,
    result: status === 'succeeded' ? result : null,
    error_code: status === 'failed' ? 'failed' : null,
    error_message: status === 'failed' ? '识别失败' : null,
  }
}

beforeEach(() => {
  vi.resetAllMocks()
  identity.token = 'token'
  identity.owner = 1
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})
afterEach(() => vi.useRealTimers())

describe('recognition recovery', () => {
  it('polls until success, applies candidates once, and stops when hidden', async () => {
    vi.useFakeTimers()
    vi.mocked(createRecognitionTask).mockResolvedValue({ task_id: 7, status: 'pending' })
    vi.mocked(getRecognitionTask).mockResolvedValueOnce(task('processing')).mockResolvedValue(task('succeeded'))
    const apply = vi.fn()
    const flow = createRecognitionState(() => identity, apply)
    flow.show()
    await flow.start('uploads/a.jpg')
    await vi.advanceTimersByTimeAsync(0)
    expect(flow.state.status).toBe('processing')
    expect(uni.setStorageSync).toHaveBeenCalledWith('wardrobe-recognition-task', { owner: 1, taskId: 7, imageRef: 'uploads/a.jpg' })
    flow.hide()
    await vi.advanceTimersByTimeAsync(5000)
    expect(getRecognitionTask).toHaveBeenCalledTimes(1)
    flow.show()
    await vi.advanceTimersByTimeAsync(0)
    expect(apply).toHaveBeenCalledWith(result, 'uploads/a.jpg')
    expect(flow.state.result).toEqual(result)
    flow.hide()
    flow.show()
    await vi.advanceTimersByTimeAsync(0)
    expect(apply).toHaveBeenCalledOnce()
    flow.hide()
  })

  it('recovers only the owner task and ignores stale account and hidden responses', async () => {
    vi.mocked(uni.getStorageSync).mockReturnValue({ owner: 1, taskId: 7, imageRef: 'uploads/a.jpg' })
    let resolve!: (value: ReturnType<typeof task>) => void
    vi.mocked(getRecognitionTask).mockReturnValue(new Promise(done => resolve = done))
    const apply = vi.fn()
    const flow = createRecognitionState(() => identity, apply)
    flow.show()
    expect(flow.state.taskId).toBe(7)
    flow.hide()
    identity.token = 'other'
    identity.owner = 2
    resolve(task('succeeded'))
    await flushPromises()
    expect(apply).not.toHaveBeenCalled()
    flow.clear()
    flow.show()
    expect(flow.state.taskId).toBe(0)
    expect(uni.removeStorageSync).toHaveBeenCalled()
    flow.hide()
  })

  it('allows a failed task to be abandoned for manual entry and reports storage failure', async () => {
    vi.mocked(createRecognitionTask).mockResolvedValue({ task_id: 7, status: 'pending' })
    vi.mocked(getRecognitionTask).mockResolvedValue(task('failed'))
    vi.mocked(uni.setStorageSync).mockImplementation(() => {
      throw new Error('full')
    })
    const flow = createRecognitionState(() => identity, vi.fn())
    flow.show()
    await flow.start('uploads/a.jpg')
    await flushPromises()
    expect(flow.state.error).toBe('识别失败')
    expect(flow.state.storageWarning).toContain('退出后可能无法恢复')
    flow.clear()
    expect(flow.state.taskId).toBe(0)
    flow.hide()
  })

  it('stops polling after the limit and resumes on request', async () => {
    vi.useFakeTimers()
    vi.mocked(createRecognitionTask).mockResolvedValue({ task_id: 7, status: 'pending' })
    vi.mocked(getRecognitionTask).mockResolvedValue(task('pending'))
    const flow = createRecognitionState(() => identity, vi.fn())
    flow.show()
    await flow.start('uploads/a.jpg')
    await vi.advanceTimersByTimeAsync(120000)
    expect(getRecognitionTask).toHaveBeenCalledTimes(60)
    expect(flow.state.error).toContain('等待时间较长')
    expect(flow.state.queryPaused).toBe(true)
    flow.resume()
    await vi.advanceTimersByTimeAsync(0)
    expect(getRecognitionTask).toHaveBeenCalledTimes(61)
    expect(flow.state.queryPaused).toBe(false)
    flow.hide()
  })

  it('pauses after a query error and resumes the same task without creating another', async () => {
    vi.mocked(createRecognitionTask).mockResolvedValue({ task_id: 7, status: 'pending' })
    vi.mocked(getRecognitionTask)
      .mockRejectedValueOnce(new Error('网络中断'))
      .mockResolvedValueOnce(task('succeeded'))
    const apply = vi.fn()
    const flow = createRecognitionState(() => identity, apply)
    flow.show()
    await flow.start('uploads/a.jpg')
    await flushPromises()

    expect(flow.state.queryPaused).toBe(true)
    expect(flow.state.status).toBe('pending')
    expect(flow.state.error).toContain('自动查询已暂停')

    flow.resume()
    await flushPromises()
    expect(flow.state.queryPaused).toBe(false)
    expect(flow.state.status).toBe('succeeded')
    expect(createRecognitionTask).toHaveBeenCalledOnce()
    expect(getRecognitionTask).toHaveBeenCalledTimes(2)
    expect(apply).toHaveBeenCalledOnce()
    flow.hide()
  })

  it('does not persist a late task from the previous account', async () => {
    let resolve!: (value: { task_id: number, status: 'pending' }) => void
    vi.mocked(createRecognitionTask).mockReturnValue(new Promise(done => resolve = done))
    const flow = createRecognitionState(() => ({ ...identity }), vi.fn())
    flow.show()
    const request = flow.start('uploads/a.jpg')
    identity.token = 'other'
    identity.owner = 2
    resolve({ task_id: 7, status: 'pending' })
    await request
    expect(uni.setStorageSync).not.toHaveBeenCalled()
    expect(flow.state.taskId).toBe(0)
    flow.hide()
  })

  it('reports an unavailable task without treating it as a missing garment', async () => {
    vi.mocked(uni.getStorageSync).mockReturnValue({ owner: 1, taskId: 7, imageRef: 'uploads/a.jpg' })
    vi.mocked(getRecognitionTask).mockRejectedValue({ code: 404 })
    const flow = createRecognitionState(() => identity, vi.fn())
    flow.show()
    await flushPromises()
    expect(flow.state.error).toContain('识别任务不存在或无权查看')
    flow.hide()
  })

  it('clears local task data on logout even after the page is gone', () => {
    const account = reactive({ token: 'token', owner: 1 })
    const warning = vi.spyOn(console, 'warn').mockImplementation(() => {})
    ensureRecognitionSessionCleanup(() => account)
    account.token = ''
    expect(uni.removeStorageSync).toHaveBeenCalledWith('wardrobe-recognition-task')
    expect(warning).not.toHaveBeenCalled()
    vi.mocked(uni.removeStorageSync).mockImplementationOnce(() => {
      throw new Error('sensitive task, image and identity')
    })
    account.token = 'new-token'
    expect(() => {
      account.owner = 2
    }).not.toThrow()
    expect(warning).toHaveBeenCalledExactlyOnceWith('本机数据清理失败')
    warning.mockRestore()
  })
})
