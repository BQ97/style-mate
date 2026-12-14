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
    uploadCustomerSubject: mocks.uploadSubject,
    retryCustomerSubject: mocks.retrySubject,
    setDefaultCustomerSubject: mocks.setDefault,
  }
})

let load: (query: Record<string, string>) => void
let show: () => void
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
  vi.stubGlobal('onUnload', (fn: typeof unload) => {
    unload = fn
  })
  mocks.token = reactive({ hasLogin: true, validToken: 'a', ensureValidSession: () => true })
  mocks.photo.state = reactive({ status: 'empty', localPath: '', imagePath: '', progress: 0, error: '' })
  mocks.photo.reset.mockReset().mockImplementation(() => Object.assign(mocks.photo.state, { status: 'empty', localPath: '', imagePath: '' }))
  mocks.outfits.mockReset().mockResolvedValue({ data: [detail.outfit], lastPage: 1 })
  mocks.outfit.mockReset().mockResolvedValue(detail)
  mocks.usage.mockReset().mockResolvedValue({ limit: 10, used: 2, remaining: 8, resets_at: '2026-12-13T16:00:00Z' })
  mocks.wardrobe.mockReset().mockResolvedValue({ data: [{ id: 4, category: 'tops', color: null, image_ref: 'garments/a.jpg' }], last_page: 1 })
  mocks.products.mockReset().mockResolvedValue({ data: [{ id: 5, category: 'coat', color: null, image_ref: 'garments/b.jpg' }], lastPage: 1 })
  mocks.create.mockReset().mockResolvedValue(7)
  mocks.task.mockReset().mockResolvedValue(task)
  mocks.history.mockReset().mockResolvedValue({ data: [task], lastPage: 1 })
  mocks.delete.mockReset().mockResolvedValue(undefined)
  mocks.defaultSubject.mockReset().mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
  mocks.uploadSubject.mockReset()
  mocks.retrySubject.mockReset()
  mocks.setDefault.mockReset().mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
})
const options = { global: { stubs: { GarmentImage: true } } }
afterEach(() => vi.unstubAllEnvs())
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
    await wrapper.findAll('view').find(item => item.text().includes('tops ·') && item.classes().includes('items-center'))!.trigger('click')
    await button(wrapper, '获准门店商品').trigger('click')
    await flushPromises()
    await wrapper.findAll('view').find(item => item.text().includes('coat ·') && item.classes().includes('items-center'))!.trigger('click')
    await button(wrapper, '创建试穿任务').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith({ subject_id: 12, garment_ids: [4, 5] })
    mocks.token.validToken = 'b'
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务 #7')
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
    for (const base of ['', 'http://example.test/storage']) {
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
