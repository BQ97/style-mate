import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, reactive, ref, watch } from 'vue'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  token: { hasLogin: true, validToken: 'a', ensureValidSession: () => true },
  photo: { state: { status: 'empty', localPath: '', imagePath: '', progress: 0, error: '' }, choose: vi.fn(), upload: vi.fn(), cancel: vi.fn(), reset: vi.fn() },
  outfits: vi.fn(),
  outfit: vi.fn(),
  usage: vi.fn(),
  wardrobe: vi.fn(),
  products: vi.fn(),
  create: vi.fn(),
  task: vi.fn(),
  history: vi.fn(),
  delete: vi.fn(),
  defaultSubject: vi.fn(),
  getSubject: vi.fn(),
  uploadSubject: vi.fn(),
  retrySubject: vi.fn(),
  setDefault: vi.fn(),
}))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/hooks/useCustomerImage', () => ({ useCustomerImage: () => mocks.photo }))
vi.mock('@/api/outfit', () => ({ listOutfits: mocks.outfits, getOutfit: mocks.outfit, getDailyUsage: mocks.usage }))
vi.mock('@/api/styling', () => ({ getProducts: mocks.products }))
vi.mock('@/api/wardrobe', () => ({ getWardrobePage: mocks.wardrobe }))
vi.mock('@/api/try-on', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/api/try-on')>()
  return {
    ...actual,
    createTryOnTask: mocks.create,
    getTryOnTask: mocks.task,
    listTryOnTasks: mocks.history,
    deleteTryOnTask: mocks.delete,
    getDefaultCustomerSubject: mocks.defaultSubject,
    getCustomerSubject: mocks.getSubject,
    uploadCustomerSubject: mocks.uploadSubject,
    retryCustomerSubject: mocks.retrySubject,
    setDefaultCustomerSubject: mocks.setDefault,
  }
})

let load: (query: Record<string, string>) => void
let show: () => void
let hide: () => void
let unload: () => void
const task = { task_id: 7, status: 'succeeded', outfit_id: null, result: { image_ref: 'results/a.jpg' }, error_code: null, error_message: null }
const detail = { outfit: { id: 3, status: 'saved', title: '通勤', description: null, conditions: null }, items: [{ garment_id: 4, position: 1, item_snapshot: { id: 4, category: 'tops', color: null, image_ref: 'garments/a.jpg' } }] }
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find(item => item.text().includes(text))!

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
  vi.stubGlobal('uni', { ...uni, chooseMedia: vi.fn<typeof uni.chooseMedia>() })
  vi.mocked(uni.chooseMedia).mockReset()
  mocks.token = reactive({ hasLogin: true, validToken: 'a', ensureValidSession: () => true })
  mocks.photo.state = reactive({ status: 'empty', localPath: '', imagePath: '', progress: 0, error: '' })
  mocks.photo.reset.mockReset().mockImplementation(() => Object.assign(mocks.photo.state, { status: 'empty', localPath: '', imagePath: '' }))
  mocks.outfits.mockReset().mockResolvedValue({ data: [detail.outfit], lastPage: 1 })
  mocks.outfit.mockReset().mockResolvedValue(detail)
  mocks.usage.mockReset().mockResolvedValue({ limit: 10, used: 2, remaining: 8, resets_at: '2026-12-13T16:00:00Z' })
  mocks.wardrobe.mockReset().mockResolvedValue({ data: [{ id: 4, category: 'tops', category_label: '上衣', color: null, color_label: null, image_ref: 'garments/a.jpg' }], last_page: 1 })
  mocks.products.mockReset().mockResolvedValue({ data: [{ id: 5, category: 'coat', category_label: '外套', color: null, color_label: null, image_ref: 'garments/b.jpg' }], lastPage: 1 })
  mocks.create.mockReset().mockResolvedValue(7)
  mocks.task.mockReset().mockResolvedValue(task)
  mocks.history.mockReset().mockResolvedValue({ data: [task], lastPage: 1 })
  mocks.delete.mockReset().mockResolvedValue(undefined)
  mocks.defaultSubject.mockReset().mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
  mocks.getSubject.mockReset()
  mocks.uploadSubject.mockReset()
  mocks.retrySubject.mockReset()
  mocks.setDefault.mockReset().mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
})
const options = { global: { stubs: { GarmentImage: true } } }
afterEach(() => {
  vi.unstubAllEnvs()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})
describe('try-on page', () => {
  it('validates a direct saved outfit and requires explicit photo upload', async () => {
    mocks.defaultSubject.mockResolvedValue({ subject_id: null, status: 'none', image_url: null })
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    expect(mocks.outfit).toHaveBeenCalledWith(3)
    expect(wrapper.text()).toContain('已选：通勤')
    expect(wrapper.text()).toContain('剩余 8 / 10')
    await button(wrapper, '创建试穿任务').trigger('click')
    expect(wrapper.text()).toContain('请先上传并完成本人照片主体分析')
    expect(mocks.create).not.toHaveBeenCalled()
    unload()
    wrapper.unmount()
  })
  it('retains garment selections across sources and clears sensitive state on account change', async () => {
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    await button(wrapper, '个人衣橱').trigger('click')
    await flushPromises()
    await wrapper.findAll('view').find(item => item.text().includes('上衣 ·') && item.classes().includes('items-center'))!.trigger('click')
    await button(wrapper, '获准门店商品').trigger('click')
    await flushPromises()
    await wrapper.findAll('view').find(item => item.text().includes('外套 ·') && item.classes().includes('items-center'))!.trigger('click')
    await button(wrapper, '创建试穿任务').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 12, garment_ids: [4, 5], apply_as_default_subject: false })
    expect(mocks.uploadSubject).not.toHaveBeenCalled()
    expect(mocks.getSubject).not.toHaveBeenCalled()
    mocks.token.validToken = 'b'
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务 #7')
    unload()
    wrapper.unmount()
  })
  it('restores the latest task from history and polls until it completes', async () => {
    vi.useFakeTimers()
    const pending = { ...task, status: 'processing' as const, result: null }
    mocks.history.mockResolvedValue({ data: [pending], lastPage: 1 })
    mocks.task.mockResolvedValueOnce(pending).mockResolvedValueOnce(task)
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('任务 #7 · 生成中')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(wrapper.text()).toContain('任务 #7 · 已完成')
    hide()
    unload()
    wrapper.unmount()
  })
  it('requires an explicit selection and does not fall back to a default after new-photo analysis fails', async () => {
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    await button(wrapper, '创建试穿任务').trigger('click')
    expect(wrapper.text()).toContain('请先选择一个已保存方案')
    expect(mocks.create).not.toHaveBeenCalled()

    vi.mocked(uni.chooseMedia).mockImplementation((options) => {
      options.success?.({
        tempFiles: [{ tempFilePath: '/tmp/person.jpg', size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
        type: 'image',
        errMsg: 'chooseMedia:ok',
      })
    })
    mocks.uploadSubject.mockRejectedValueOnce(new Error('主体分析失败'))
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(button(wrapper, '创建试穿任务').attributes('disabled')).toBeDefined()
    expect(mocks.create).not.toHaveBeenCalled()
    unload()
    wrapper.unmount()
  })
  it('shows the photo appearance candidate after subject analysis', async () => {
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    const wrapper = mount(Page, options)
    load({})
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
    expect(wrapper.text()).toContain('照片外观候选：女')
    unload()
    wrapper.unmount()
  })
  it('restores a pending replacement prompt from task history without caching the new photo', async () => {
    const replacement = { ...task, subject_id: 44, binding_status: 'replacement_pending' }
    mocks.history.mockResolvedValue({ data: [replacement], lastPage: 1 })
    mocks.task.mockResolvedValue(replacement)
    mocks.setDefault.mockResolvedValue({ subject_id: 44, status: 'succeeded', image_url: 'subjects/replacement.jpg' })
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('是否将新主体设为默认')
    await button(wrapper, '确认更换').trigger('click')
    await flushPromises()
    expect(mocks.setDefault).toHaveBeenCalledWith(44, 12)
    expect(wrapper.text()).not.toContain('是否将新主体设为默认')
    expect(wrapper.text()).toContain('已绑定默认主体 #44')
    unload()
    wrapper.unmount()
  })
  it('ignores a photo-analysis response after the account changes', async () => {
    let resolve!: (value: { subject_id: number, subject_analysis_task_id: number, image_url: string, status: 'succeeded', error_code: null, error_message: null }) => void
    mocks.uploadSubject.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = mount(Page, options)
    load({})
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
    mocks.token.validToken = 'other-account'
    resolve({ subject_id: 99, subject_analysis_task_id: 101, image_url: 'subjects/private.jpg', status: 'succeeded', error_code: null, error_message: null })
    await flushPromises()
    expect(wrapper.text()).not.toContain('主体分析已完成')
    expect(wrapper.text()).not.toContain('subjects/private.jpg')
    unload()
    wrapper.unmount()
  })
  it('polls a pending subject analysis and submits the try-on once', async () => {
    vi.useFakeTimers()
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'pending', appearance_gender: null, error_code: null, error_message: null })
    mocks.getSubject.mockResolvedValueOnce({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'processing', appearance_gender: null, error_code: null, error_message: null })
      .mockResolvedValueOnce({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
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
    expect(wrapper.text()).toContain('正在分析您的体型与主体特征')
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    expect(button(wrapper, '创建试穿任务').attributes('disabled')).toBeDefined()
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(mocks.create).toHaveBeenCalledOnce()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: false })
    unload()
    wrapper.unmount()
  })
  it('keeps failed subject analysis out of try-on creation and resumes after retry', async () => {
    mocks.uploadSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'failed', appearance_gender: null, error_code: 'analysis_failed', error_message: '分析未完成' })
    mocks.retrySubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'processing', appearance_gender: null, error_code: null, error_message: null })
    mocks.getSubject.mockResolvedValue({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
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
    expect(wrapper.text()).toContain('分析未完成')
    expect(button(wrapper, '创建试穿任务').attributes('disabled')).toBeDefined()
    expect(mocks.create).not.toHaveBeenCalled()

    await button(wrapper, '重试主体分析').trigger('click')
    await flushPromises()
    expect(mocks.retrySubject).toHaveBeenCalledWith(13)
    expect(mocks.getSubject).toHaveBeenCalledWith(13)
    expect(mocks.create).toHaveBeenCalledOnce()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: false })
    unload()
    wrapper.unmount()
  })
  it('applies a successful new subject as the default only when requested', async () => {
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
    await button(wrapper, '应用为我的默认主体').trigger('click')
    resolve({ subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null })
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3, apply_as_default_subject: true })
    unload()
    wrapper.unmount()
  })
  it('requires a history check and explicit confirmation after an uncertain submission', async () => {
    mocks.create.mockRejectedValueOnce({ type: 'Network', message: '网络错误' }).mockResolvedValueOnce(8)
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    show()
    await flushPromises()
    let resolveHistory!: (value: { data: typeof task[], lastPage: number }) => void
    mocks.history.mockReturnValueOnce(new Promise((done) => {
      resolveHistory = done
    }))
    await button(wrapper, '创建试穿任务').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledTimes(1)
    expect(button(wrapper, '已检查历史，确认重新提交').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('请求可能已创建任务')
    resolveHistory({ data: [task], lastPage: 1 })
    await flushPromises()
    expect(button(wrapper, '已检查历史，确认重新提交').attributes('disabled')).toBeUndefined()
    await button(wrapper, '已检查历史，确认重新提交').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls.at(-1)![0]!
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(button(wrapper, '创建试穿任务').attributes('disabled')).toBeUndefined()
    await button(wrapper, '创建试穿任务').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledTimes(2)
    unload()
    wrapper.unmount()
  })
  it('ignores a prior account response and rejects invalid route parameters', async () => {
    let resolve!: (value: typeof detail) => void
    mocks.outfit.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = mount(Page, options)
    load({ outfit_id: '3' })
    mocks.token.validToken = 'b'
    resolve(detail)
    await flushPromises()
    expect(wrapper.text()).not.toContain('已选：通勤')
    unload()
    wrapper.unmount()
    const next = mount(Page, options)
    load({ outfit_id: '1e2' })
    await flushPromises()
    expect(next.text()).toContain('方案编号无效')
    expect(mocks.outfit).toHaveBeenCalledTimes(1)
    unload()
    next.unmount()
  })
  it('only deletes after confirmation and ignores confirmations from a prior account', async () => {
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    await button(wrapper, '删除').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls.at(-1)![0]!
    expect(modal.content).toContain('不保证删除上传原图')
    modal.success?.({ confirm: false, cancel: true, errMsg: '' })
    expect(mocks.delete).not.toHaveBeenCalled()
    mocks.token.validToken = 'b'
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.delete).not.toHaveBeenCalled()
    show()
    await flushPromises()
    await button(wrapper, '删除').trigger('click')
    const next = vi.mocked(uni.showModal).mock.calls.at(-1)![0]!
    next.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.delete).toHaveBeenCalledWith(7)
    unload()
    wrapper.unmount()
  })
  it('distinguishes public image configuration errors from image load failures and retries', async () => {
    for (const base of ['', 'ftp://example.test/storage']) {
      vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', base)
      const wrapper = mount(Page, options)
      load({})
      show()
      await flushPromises()
      await wrapper.findAll('text').find(item => item.text().includes('任务 #7 · 已完成'))!.trigger('click')
      await flushPromises()
      expect(wrapper.text()).toContain('公开图片地址未配置或配置无效')
      unload()
      wrapper.unmount()
    }
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
    const wrapper = mount(Page, options)
    load({})
    show()
    await flushPromises()
    await wrapper.findAll('text').find(item => item.text().includes('任务 #7 · 已完成'))!.trigger('click')
    await flushPromises()
    expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/results/a.jpg')
    await wrapper.find('image').trigger('error')
    expect(wrapper.text()).toContain('结果图片加载失败')
    await button(wrapper, '刷新状态').trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('结果图片加载失败')
    expect(wrapper.find('image').exists()).toBe(true)
    unload()
    wrapper.unmount()
  })
})
