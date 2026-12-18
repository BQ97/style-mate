import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { onUnmounted, ref, watch } from 'vue'
import Detail from './saved-detail.vue'
import List from './saved-list.vue'

const mocks = vi.hoisted(() => ({
  list: vi.fn(),
  detail: vi.fn(),
  task: vi.fn(),
  create: vi.fn(),
  favorite: vi.fn(),
  remove: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
  user: { userInfo: { id: 1 }, fetchUserInfo: vi.fn() },
}))
vi.mock('@/api/saved-outfits', () => ({
  savedOutfits: mocks.list,
  savedOutfit: mocks.detail,
  mannequinRender: mocks.task,
  createMannequinRender: mocks.create,
  setSavedFavorite: mocks.favorite,
  deleteSavedOutfit: mocks.remove,
}))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
let show: () => void
let hide: () => void
let load: (query: { id: string }) => void
let reachBottom: () => void
let storage: Record<string, unknown>
function detail() {
  return {
    outfit: { id: 8, status: 'saved', title: '通勤', description: '舒适', conditions: { generated_reasons: [{ garment_id: 3, reason: '协调' }] }, store_id: null, service_id: null, favorited: false, mannequin_image_ref: null },
    items: [{ garment_id: null, position: 1, item_snapshot: { id: 3, category: 'tops', color: null, image_ref: null } }],
  }
}
const failed = { task_id: 12, outfit_id: 8, status: 'failed', error_code: 'stale_outfit', error_message: '方案已变化' }
const options = { global: { stubs: { 'GarmentImage': true, 'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' } } } }
beforeEach(() => {
  vi.clearAllMocks()
  storage = {}
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onUnmounted', onUnmounted)
  vi.stubGlobal('onShow', (callback: typeof show) => {
    show = callback
  })
  vi.stubGlobal('onHide', (callback: typeof hide) => {
    hide = callback
  })
  vi.stubGlobal('onLoad', (callback: typeof load) => {
    load = callback
  })
  vi.stubGlobal('onReachBottom', (callback: typeof reachBottom) => {
    reachBottom = callback
  })
  vi.stubGlobal('uni', {
    getStorageSync: (key: string) => storage[key],
    setStorageSync: (key: string, value: unknown) => { storage[key] = value },
    removeStorageSync: (key: string) => { delete storage[key] },
    navigateTo: vi.fn(),
    navigateBack: vi.fn(),
  })
  mocks.detail.mockReset().mockImplementation(async () => detail())
  mocks.list.mockReset().mockResolvedValue({ data: [detail().outfit], lastPage: 1 })
  mocks.task.mockReset().mockResolvedValue(failed)
  mocks.create.mockReset().mockResolvedValue(13)
  mocks.favorite.mockReset().mockResolvedValue(undefined)
  mocks.token.hasLogin = true
  mocks.token.validToken = 'token'
})
describe('saved pages', () => {
  it('loads real snapshots and applies favorite filtering', async () => {
    const wrapper = mount(List, options)
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('1 件单品')
    await wrapper.findAll('button')[1].trigger('click')
    await flushPromises()
    expect(mocks.list).toHaveBeenLastCalledWith(1, true)
    wrapper.unmount()
  })
  it('loads the next saved page when the list reaches its end', async () => {
    mocks.list.mockResolvedValueOnce({ data: [detail().outfit], lastPage: 2 }).mockResolvedValueOnce({ data: [], lastPage: 2 })
    const wrapper = mount(List, options)
    show()
    await flushPromises()
    reachBottom()
    await flushPromises()
    expect(mocks.list).toHaveBeenNthCalledWith(1, 1, false)
    expect(mocks.list).toHaveBeenNthCalledWith(2, 2, false)
    wrapper.unmount()
  })
  it('shows a pending render state in the saved outfit list', async () => {
    mocks.task.mockResolvedValue({ ...failed, status: 'processing', error_code: null, error_message: null })
    storage['saved-outfit-render:1:8'] = 12
    const wrapper = mount(List, options)
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('展示图生成中')
    wrapper.unmount()
  })
  it('restores a failed task, retains snapshots and retries independently', async () => {
    storage['saved-outfit-render:1:8'] = 12
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('方案已变化')
    expect(wrapper.text()).toContain('协调')
    mocks.task.mockResolvedValue({ ...failed, task_id: 13 })
    const button = wrapper.findAll('button').find(item => item.text().includes('重试生成'))!
    await button.trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith(8)
    expect(storage['saved-outfit-render:1:8']).toBe(13)
    wrapper.unmount()
  })
  it('never displays task result instead of the current outfit image', async () => {
    storage['saved-outfit-render:1:8'] = 12
    mocks.task.mockResolvedValue({ ...failed, status: 'succeeded', error_code: null, error_message: null, result: { image_ref: 'old.jpg' } })
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('当前方案没有有效展示图')
    expect(wrapper.findComponent({ name: 'GarmentImage' }).props('path')).toBeNull()
    hide()
    wrapper.unmount()
  })
  it('displays only the current mannequin image reference after a render succeeds', async () => {
    storage['saved-outfit-render:1:8'] = 12
    const current = detail()
    current.outfit.mannequin_image_ref = 'renders/current.png'
    mocks.detail.mockResolvedValueOnce(detail()).mockResolvedValueOnce(current)
    mocks.task.mockResolvedValue({ ...failed, status: 'succeeded', error_code: null, error_message: null, result: { image_ref: 'renders/task-response.png' } })
    const wrapper = mount(Detail, {
      ...options,
      global: {
        ...options.global,
        stubs: {
          ...options.global.stubs,
          MannequinImage: { props: ['path'], template: '<view>{{ path }}</view>' },
        },
      },
    })
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('renders/current.png')
    expect(wrapper.text()).not.toContain('renders/task-response.png')
    wrapper.unmount()
  })
  it('saves a submitted task for recovery even if the page was hidden before the response', async () => {
    let resolve!: (value: number) => void
    mocks.create.mockReturnValue(new Promise<number>((done) => {
      resolve = done
    }))
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('生成展示图'))!.trigger('click')
    hide()
    resolve(13)
    await flushPromises()
    expect(storage['saved-outfit-render:1:8']).toBe(13)
    expect(mocks.task).not.toHaveBeenCalled()
    show()
    await flushPromises()
    expect(mocks.task).toHaveBeenCalledWith(13, 8)
    wrapper.unmount()
  })
  it('applies a confirmed favorite without submitting another task', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text() === '收藏')!.trigger('click')
    await flushPromises()
    expect(mocks.favorite).toHaveBeenCalledWith(8, true)
    expect(wrapper.text()).toContain('取消收藏')
    expect(mocks.create).not.toHaveBeenCalled()
    wrapper.unmount()
  })
  it('opens try-on for the saved outfit without changing the mannequin task', async () => {
    storage['saved-outfit-render:1:8'] = 12
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text() === '本人试穿')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/try-on/index?outfit_id=8' })
    expect(mocks.create).not.toHaveBeenCalled()
    expect(storage['saved-outfit-render:1:8']).toBe(12)
    expect(wrapper.text()).toContain('方案已变化')
    wrapper.unmount()
  })
  it('explains that adding a wardrobe photo requires a newly generated saved outfit', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('衣橱补图不会更新此方案快照')
    expect(wrapper.text()).toContain('重新选衣物、发起新的搭配生成并保存新方案')
    expect(wrapper.text()).toContain('原文字方案会保留')
    expect(wrapper.text()).toContain('组合也可能不同')
    hide()
    // A wardrobe photo update does not alter this saved snapshot.
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('衣橱补图不会更新此方案快照')
    await wrapper.findAll('button').find(item => item.text() === '去创建新方案')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/outfit/editor' })
    expect(mocks.create).not.toHaveBeenCalled()
    wrapper.unmount()
  })
  it('does not show missing-photo recovery when snapshots already contain photos', async () => {
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.items[0].item_snapshot.image_ref = 'photos/new.jpg' as never
      return current
    })
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).not.toContain('衣橱补图不会更新此方案快照')
    wrapper.unmount()
  })
  it('hides previously loaded detail when access is revoked', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    mocks.detail.mockRejectedValueOnce(new Error('方案不存在'))
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('方案不存在')
    expect(wrapper.text()).not.toContain('协调')
    wrapper.unmount()
  })
})
