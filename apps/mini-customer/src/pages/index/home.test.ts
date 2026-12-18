import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive, ref, watch } from 'vue'
import Home from './index.vue'

const mocks = vi.hoisted(() => ({
  wardrobe: vi.fn(),
  outfits: vi.fn(),
  recognition: vi.fn(),
  plan: vi.fn(),
  token: { hasLogin: false, validToken: '' },
  user: { userInfo: { id: 0 }, fetchUserInfo: vi.fn() },
  local: { ownerId: 0, taskId: 0 },
}))
vi.mock('@/api/wardrobe', () => ({ getWardrobePage: mocks.wardrobe }))
vi.mock('@/api/saved-outfits', () => ({ savedOutfits: mocks.outfits }))
vi.mock('@/api/recognition', () => ({ getRecognitionTask: mocks.recognition }))
vi.mock('@/api/outfit', () => ({ getPlan: mocks.plan }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
vi.mock('@/store/outfit-task', () => ({ useOutfitTaskStore: () => mocks.local }))

let show: () => void
let storage: unknown
const options = { global: { stubs: {
  'GarmentImage': true,
  'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
  'wd-cell': { props: ['title', 'label'], template: '<div @click="$emit(\'click\')">{{ title }} {{ label }}<slot name="prefix" /><slot name="suffix" /></div>' },
} } }

beforeEach(() => {
  vi.clearAllMocks()
  mocks.token = reactive({ hasLogin: true, validToken: 'one' })
  mocks.user = reactive({ userInfo: { id: 1 }, fetchUserInfo: vi.fn() })
  mocks.local = reactive({ ownerId: 1, taskId: 9 })
  storage = { owner: 1, taskId: 8, imageRef: 'uploads/image.jpg' }
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('onHide', vi.fn())
  vi.stubGlobal('onUnload', vi.fn())
  vi.stubGlobal('uni', { navigateTo: vi.fn(), switchTab: vi.fn(), getStorageSync: () => storage })
  mocks.wardrobe.mockReset().mockResolvedValue({ data: [{
    id: 3,
    customer_id: 1,
    store_id: null,
    category: 'tops',
    category_id: 1,
    category_label: '上衣',
    subcategory: null,
    subcategory_id: null,
    subcategory_label: null,
    color: 'blue',
    color_id: 4,
    color_label: '蓝色',
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    gender: null,
    top_role: null,
    seasons: ['spring'],
    season_ids: [7],
    season_labels: ['春季'],
    occasions: [],
    occasion_ids: [],
    occasion_labels: [],
    image_ref: null,
    source: 'manual',
    notes: null,
  }] })
  mocks.outfits.mockReset().mockResolvedValue({ data: [{ id: 5, title: '通勤', description: '舒适' }] })
  mocks.recognition.mockReset().mockResolvedValue({ status: 'failed' })
  mocks.plan.mockReset().mockResolvedValue({ status: 'processing' })
})

describe('首页真实数据', () => {
  it('展示本人数据、本机任务并导航至实际页面', async () => {
    const wrapper = mount(Home, options)
    show()
    await flushPromises()
    expect(mocks.wardrobe).toHaveBeenCalledWith(1, 2, {})
    expect(mocks.outfits).toHaveBeenCalledWith(1, false)
    expect(wrapper.text()).toContain('上衣')
    expect(wrapper.text()).toContain('蓝色')
    expect(wrapper.text()).toContain('春季')
    expect(wrapper.text()).toContain('通勤')
    expect(wrapper.text()).toContain('暂无法获取任务列表')
    expect(wrapper.text()).toContain('失败，请查看并重试')
    expect(wrapper.text()).toContain('进行中')
    await wrapper.findAll('text').find(v => v.text() === '上衣')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/wardrobe/detail?id=3' })
    await wrapper.findAll('text').find(v => v.text() === '通勤')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/saved-detail?id=5' })
    await wrapper.findAll('div').find(v => v.text().includes('虚拟试穿') && v.text().includes('预览一套'))!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/try-on/index' })
    await wrapper.findAll('div').find(v => v.text().includes('AI 搭配') && v.text().includes('从自己的衣橱'))!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/editor' })
    await wrapper.findAll('div').find(v => v.text().includes('添加衣物') && v.text().includes('拍照或手动记录'))!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/wardrobe/add' })
    wrapper.unmount()
  })

  it('不查询其他账号的任务，分别显示加载失败及重试', async () => {
    storage = { owner: 2, taskId: 8, imageRef: 'uploads/image.jpg' }
    mocks.local.ownerId = 2
    mocks.wardrobe.mockRejectedValueOnce(new Error('offline'))
    mocks.outfits.mockResolvedValueOnce({ data: [] })
    const wrapper = mount(Home, options)
    show()
    await flushPromises()
    expect(mocks.recognition).not.toHaveBeenCalled()
    expect(mocks.plan).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('衣物加载失败')
    expect(wrapper.text()).toContain('暂无已保存方案')
    await wrapper.findAll('button').find(b => b.text() === '重试')!.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('上衣')
    wrapper.unmount()
  })

  it('切换账号后丢弃旧请求并提示登录', async () => {
    let resolve!: (value: unknown) => void
    mocks.wardrobe.mockReturnValueOnce(new Promise((r) => {
      resolve = r
    }))
    const wrapper = mount(Home, options)
    show()
    mocks.token.hasLogin = false
    mocks.token.validToken = ''
    resolve({ data: [{ id: 3, category: '私人衣物' }] })
    await flushPromises()
    expect(wrapper.text()).not.toContain('私人衣物')
    expect(wrapper.text()).not.toContain('通勤')
    expect(wrapper.text()).toContain('登录后查看自己的衣橱')
    wrapper.unmount()
  })

  it('任务查询失败时保留其他可查询任务并允许重试', async () => {
    mocks.recognition.mockRejectedValueOnce(new Error('offline'))
    const wrapper = mount(Home, options)
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('AI 搭配 · 进行中')
    expect(wrapper.text()).toContain('部分任务状态无法获取')
    await wrapper.findAll('button').find(button => button.text() === '重试')!.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('添加衣物 · 失败')
    expect(wrapper.text()).not.toContain('部分任务状态无法获取')
    wrapper.unmount()
  })
})
