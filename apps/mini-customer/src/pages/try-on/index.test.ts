import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, reactive, ref, watch } from 'vue'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  token: { hasLogin: true, validToken: 'a', ensureValidSession: () => true },
  user: { userInfo: { id: 12 }, fetchUserInfo: vi.fn() },
  store: {
    tryOnTaskId: 0,
    tryOnOutfitId: 0,
    setTryOnTaskId: vi.fn(),
    setTryOnOutfitId: vi.fn(),
  },
  getOutfit: vi.fn(),
  create: vi.fn(),
  task: vi.fn(),
  history: vi.fn(),
  defaultSubject: vi.fn(),
  getSubject: vi.fn(),
  uploadSubject: vi.fn(),
  retrySubject: vi.fn(),
  setDefault: vi.fn(),
  dismiss: vi.fn(),
}))

vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
vi.mock('@/store/outfit-task', () => ({ useOutfitTaskStore: () => mocks.store }))
vi.mock('@/api/outfit', () => ({ getOutfit: mocks.getOutfit }))
vi.mock('@/api/try-on', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/api/try-on')>()
  return {
    ...actual,
    createTryOnTask: mocks.create,
    getTryOnTask: mocks.task,
    listTryOnTasks: mocks.history,
    getDefaultCustomerSubject: mocks.defaultSubject,
    getCustomerSubject: mocks.getSubject,
    uploadCustomerSubject: mocks.uploadSubject,
    retryCustomerSubject: mocks.retrySubject,
    setDefaultCustomerSubject: mocks.setDefault,
    dismissTryOnBinding: mocks.dismiss,
  }
})

let load: (query: Record<string, string>) => void
let show: () => void
let hide: () => void
let unload: () => void
const detail = {
  outfit: { id: 3, status: 'saved', title: '通勤方案', description: '上衣与长裤的清爽组合', conditions: null, plan_gender: null },
  items: [{ garment_id: 4, position: 0, item_snapshot: { id: 4, category: 'tops', category_label: '上衣', color: null, color_label: null, image_ref: 'garments/a.jpg', source: null, gender: null, top_role: null } }],
}
const succeeded = {
  task_id: 7,
  status: 'succeeded',
  subject_id: 12,
  binding_status: 'bound',
  outfit_id: 3,
  result: { image_ref: 'results/a.jpg' },
  error_code: null,
  error_message: null,
}
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button, wd-button').find(item => item.text().includes(text))!
const options = { global: { stubs: { GarmentImage: true } } }

beforeEach(() => {
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('reactive', reactive)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onLoad', (fn: typeof load) => {
    load = fn
  })
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('onHide', (fn: typeof hide) => {
    hide = fn
  })
  vi.stubGlobal('onUnload', (fn: typeof unload) => {
    unload = fn
  })
  vi.stubGlobal('uni', { ...uni, chooseMedia: vi.fn<typeof uni.chooseMedia>(), showModal: vi.fn(), previewImage: vi.fn() })
  vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
  mocks.token = reactive({ hasLogin: true, validToken: 'a', ensureValidSession: () => true })
  mocks.user = reactive({ userInfo: { id: 12 }, fetchUserInfo: vi.fn().mockResolvedValue({ id: 12 }) })
  mocks.store = reactive({
    tryOnTaskId: 0,
    tryOnOutfitId: 0,
    setTryOnTaskId: vi.fn((value: number) => { mocks.store.tryOnTaskId = value }),
    setTryOnOutfitId: vi.fn((value: number) => { mocks.store.tryOnOutfitId = value }),
  })
  mocks.getOutfit.mockReset().mockResolvedValue(detail)
  mocks.create.mockReset().mockResolvedValue(7)
  mocks.task.mockReset().mockResolvedValue(succeeded)
  mocks.history.mockReset().mockResolvedValue({ data: [succeeded], lastPage: 1 })
  mocks.defaultSubject.mockReset().mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
  mocks.getSubject.mockReset()
  mocks.uploadSubject.mockReset()
  mocks.retrySubject.mockReset()
  mocks.setDefault.mockReset().mockResolvedValue({ subject_id: 44, status: 'succeeded', image_url: 'subjects/new.jpg' })
  mocks.dismiss.mockReset().mockResolvedValue(undefined)
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
})

describe('scheme try-on page', () => {
  it('keeps the scheme and subject cards separate from the primary action', async () => {
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    const schemeCard = wrapper.find('.scheme-card')
    expect(schemeCard.text()).toContain('通勤方案')
    expect(schemeCard.text()).not.toContain('本人照片')
    const subjectCard = wrapper.find('.subject-card')
    expect(subjectCard.text()).toContain('本人照片')
    expect(subjectCard.text()).not.toContain('通勤方案')
    expect(subjectCard.find('.subject-photo-preview').attributes('src')).toContain('subjects/person.jpg')
    await subjectCard.find('.subject-photo-preview').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: ['https://example.test/storage/subjects/person.jpg'],
      current: 'https://example.test/storage/subjects/person.jpg',
    })
    expect(subjectCard.findAll('button, wd-button').some(item => item.text().includes('一键试穿'))).toBe(false)
    const submitButton = wrapper.findAll('wd-button').find(item => item.text().includes('一键试穿'))
    expect(submitButton?.classes()).toContain('w-full')
    expect(wrapper.text()).not.toContain('每日免费额度')
    unload()
    wrapper.unmount()
  })

  it('shows only the latest result for the route scheme', async () => {
    const older = { ...succeeded, result: { image_ref: 'results/older.jpg' } }
    const latest = { ...succeeded, task_id: 8, result: { image_ref: 'results/latest.jpg' } }
    const other = { ...succeeded, task_id: 9, outfit_id: 4, result: { image_ref: 'results/other.jpg' } }
    mocks.history.mockResolvedValue({ data: [older, latest, other], lastPage: 1 })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('通勤方案')
    expect(wrapper.text()).toContain('上衣与长裤的清爽组合')
    expect(mocks.history).toHaveBeenCalledWith(1, 3)
    expect(wrapper.text()).toContain('本方案真人试穿结果')
    expect(wrapper.find('swiper').exists()).toBe(false)
    expect(wrapper.find('.latest-result-image').attributes('src')).toContain('results/latest.jpg')
    expect(wrapper.html()).not.toContain('results/older.jpg')
    expect(wrapper.text()).not.toContain('刷新状态')
    expect(wrapper.html()).not.toContain('results/other.jpg')
    unload()
    wrapper.unmount()
  })

  it('reuses the default subject and submits only the route scheme', async () => {
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 12, outfit_id: 3, apply_as_default_subject: false })
    expect(mocks.store.setTryOnTaskId).toHaveBeenCalledWith(7)
    expect(mocks.store.setTryOnOutfitId).toHaveBeenCalledWith(3)
    unload()
    wrapper.unmount()
  })

  it('uploads and analyzes a new subject before allowing one-click try-on', async () => {
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      hide()
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(uni.chooseMedia).toHaveBeenCalledWith(expect.objectContaining({ sizeType: ['compressed'] }))
    show()
    await flushPromises()
    expect(mocks.uploadSubject).toHaveBeenCalledWith('/tmp/person.jpg')
    expect(mocks.create).not.toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('本人照片分析已完成')
    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: false })
    unload()
    wrapper.unmount()
  })

  it('automatically binds the first uploaded photo after try-on succeeds', async () => {
    mocks.defaultSubject.mockReset().mockResolvedValue({ subject_id: null, status: 'none', image_url: null })
    mocks.history.mockResolvedValue({ data: [], lastPage: 1 })
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('暂无默认本人照片')
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(false)
    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('设为默认本人照片')
    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: true })
    unload()
    wrapper.unmount()
  })

  it('shows loading instead of the temporary photo until upload succeeds', async () => {
    let resolve!: (value: { subject_id: number, subject_analysis_task_id: number, image_url: string, status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null }) => void
    mocks.uploadSubject.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(wrapper.find('.subject-photo-loading').exists()).toBe(true)
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(false)
    resolve({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    await flushPromises()
    expect(wrapper.find('.subject-photo-loading').exists()).toBe(false)
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(true)
    await wrapper.find('.subject-photo-preview').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({ urls: ['/tmp/person.jpg'], current: '/tmp/person.jpg' })
    unload()
    wrapper.unmount()
  })

  it('blocks failed analysis, retries it, and then creates a task', async () => {
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'failed', appearance_gender: null, error_code: 'analysis_failed', error_message: '分析未完成' })
    mocks.retrySubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 16, image_url: 'subjects/new.jpg', status: 'processing', appearance_gender: null, error_code: null, error_message: null })
    mocks.getSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 16, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(mocks.create).not.toHaveBeenCalled()
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    await button(wrapper, '重试本人照片分析').trigger('click')
    await flushPromises()
    expect(mocks.retrySubject).toHaveBeenCalledWith(13)
    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: false })
    unload()
    wrapper.unmount()
  })

  it('restores a stored task, polls, and clears state after account switch', async () => {
    vi.useFakeTimers()
    const pending = { ...succeeded, status: 'processing', result: null }
    mocks.store.tryOnTaskId = 7
    mocks.store.tryOnOutfitId = 3
    mocks.task.mockResolvedValueOnce(pending).mockResolvedValueOnce(pending).mockResolvedValueOnce(succeeded)
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    expect(mocks.task).toHaveBeenCalledWith(7, 3)
    expect(wrapper.text()).toContain('正在为本方案生成本人试穿效果')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(wrapper.text()).toContain('本方案真人试穿结果')
    mocks.token.validToken = 'b'
    await flushPromises()
    expect(wrapper.text()).not.toContain('本方案真人试穿结果')
    unload()
    wrapper.unmount()
  })

  it('asks for replacement confirmation and dismissal does not remove the result', async () => {
    const replacement = { ...succeeded, subject_id: 44, binding_status: 'replacement_pending' }
    mocks.history.mockResolvedValue({ data: [replacement], lastPage: 1 })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('是否将新本人照片设为默认')
    await button(wrapper, '暂不处理').trigger('click')
    await flushPromises()
    expect(mocks.dismiss).toHaveBeenCalledWith(7)
    expect(wrapper.text()).not.toContain('是否将新本人照片设为默认')
    expect(wrapper.text()).toContain('本方案真人试穿结果')
    unload()
    wrapper.unmount()
  })

  it('confirms replacement through the server and updates the default subject', async () => {
    const replacement = { ...succeeded, subject_id: 44, binding_status: 'replacement_pending' }
    mocks.history.mockResolvedValue({ data: [replacement], lastPage: 1 })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    await button(wrapper, '确认更换').trigger('click')
    await flushPromises()
    expect(mocks.setDefault).toHaveBeenCalledWith(44, 12)
    expect(wrapper.text()).not.toContain('是否将新本人照片设为默认')
    expect(wrapper.text()).toContain('已绑定默认本人照片；')
    expect(wrapper.text()).not.toContain('#44')
    unload()
    wrapper.unmount()
  })

  it('rejects invalid route ids and ignores stale photo responses after account switch', async () => {
    let resolve!: (value: { subject_id: number, subject_analysis_task_id: number, image_url: string, status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null }) => void
    mocks.uploadSubject.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = mount(Page, options)
    load({ outfit_id: '1e2' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('方案编号无效')
    unload()
    wrapper.unmount()

    const next = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    await button(next, '选择本人照片').trigger('click')
    mocks.token.validToken = 'b'
    resolve({ subject_id: 99, subject_analysis_task_id: 101, image_url: 'subjects/private.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    await flushPromises()
    expect(next.text()).not.toContain('本人照片分析已完成')
    unload()
    next.unmount()
  })
})
