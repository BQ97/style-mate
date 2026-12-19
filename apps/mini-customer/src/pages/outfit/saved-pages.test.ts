import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, onUnmounted, ref, watch } from 'vue'
import Detail from './saved-detail.vue'
import List from './saved-list.vue'

const mocks = vi.hoisted(() => ({
  list: vi.fn(),
  detail: vi.fn(),
  task: vi.fn(),
  create: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
  user: { userInfo: { id: 1 }, fetchUserInfo: vi.fn() },
}))
vi.mock('@/api/saved-outfits', () => ({
  savedOutfits: mocks.list,
  savedOutfit: mocks.detail,
  mannequinRender: mocks.task,
  createMannequinRender: mocks.create,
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
const options = {
  global: {
    stubs: {
      'GarmentImage': true,
      'wd-button': {
        props: ['type'],
        template: '<button :data-type="type" @click="$emit(\'click\', $event)"><slot /></button>',
      },
      'wd-loading': {
        props: ['text'],
        template: '<div data-test="loading">{{ text }}</div>',
      },
      'MannequinImage': true,
    },
  },
}
beforeEach(() => {
  vi.clearAllMocks()
  storage = {}
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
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
  it('shows the current outfit image group and routes both list actions', async () => {
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.items[0].item_snapshot.image_ref = 'photos/current.jpg' as never
      return current
    })
    const wrapper = mount(List, options)
    show()
    await flushPromises()
    expect(wrapper.findComponent({ name: 'GarmentImage' }).props('path')).toBe('photos/current.jpg')
    await wrapper.findAll('button').find(item => item.text() === '假人穿搭')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/saved-detail?id=8' })
    await wrapper.findAll('button').find(item => item.text() === '一键试穿')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/try-on/index?outfit_id=8' })
    wrapper.unmount()
  })
  it('passes the full outfit image group to each previewable image', async () => {
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.items = [
        { garment_id: null, position: 1, item_snapshot: { id: 3, category: 'tops', color: null, image_ref: 'photos/a.jpg' } },
        { garment_id: null, position: 2, item_snapshot: { id: 4, category: 'bottoms', color: null, image_ref: 'photos/b.jpg' } },
      ] as never
      return current
    })
    const wrapper = mount(List, options)
    show()
    await flushPromises()
    const images = wrapper.findAllComponents({ name: 'GarmentImage' })
    expect(images).toHaveLength(2)
    expect(images.map(item => item.props('previewPaths'))).toEqual([
      ['photos/a.jpg', 'photos/b.jpg'],
      ['photos/a.jpg', 'photos/b.jpg'],
    ])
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
  it('animates pending detail tasks and polls until the server completes them', async () => {
    vi.useFakeTimers()
    storage['saved-outfit-render:1:8'] = 12
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.outfit.mannequin_image_ref = 'render.jpg' as never
      return current
    })
    mocks.task.mockResolvedValueOnce({ ...failed, status: 'processing', error_code: null, error_message: null })
      .mockResolvedValueOnce({ ...failed, status: 'succeeded', error_code: null, error_message: null })
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('正在生成假人展示图')
    vi.advanceTimersByTime(3000)
    await flushPromises()
    expect(mocks.task).toHaveBeenCalledTimes(2)
    wrapper.unmount()
    vi.useRealTimers()
  })
  it('restores a failed task, retains snapshots and retries independently', async () => {
    storage['saved-outfit-render:1:8'] = 12
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('方案已变化')
    expect(wrapper.text()).toContain('舒适')
    expect(wrapper.text()).not.toContain('协调')
    expect(wrapper.text()).not.toContain('收藏')
    expect(wrapper.text()).not.toContain('删除')
    expect(wrapper.text()).not.toContain('一键试穿')
    mocks.task.mockResolvedValue({ ...failed, task_id: 13 })
    const button = wrapper.findAll('button').find(item => item.text().includes('一键假人试穿'))!
    await button.trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith(8)
    expect(storage['saved-outfit-render:1:8']).toBe(13)
    wrapper.unmount()
  })
  it('places the full-width mannequin action above the display image', async () => {
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.outfit.mannequin_image_ref = 'render.jpg' as never
      return current
    })
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    const action = wrapper.findAll('button').find(item => item.text().includes('重试'))!
    expect(action.attributes('class')).toContain('w-full')
    expect(action.attributes('data-type')).toBe('primary')
    expect(wrapper.html().indexOf('重试')).toBeLessThan(wrapper.html().indexOf('假人展示图'))
    wrapper.unmount()
  })
  it('hides the mannequin display block when no image exists', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('一键假人试穿')
    expect(wrapper.text()).not.toContain('假人展示图')
    expect(wrapper.text()).not.toContain('尚未生成展示图')
    wrapper.unmount()
  })
  it('uses the task image as a fallback while the current outfit reference catches up', async () => {
    storage['saved-outfit-render:1:8'] = 12
    mocks.task.mockResolvedValue({ ...failed, status: 'succeeded', error_code: null, error_message: null, image_ref: 'old.jpg' })
    const wrapper = mount(Detail, {
      ...options,
      global: {
        ...options.global,
        stubs: {
          ...options.global.stubs,
          MannequinImage: { props: ['path'], template: '<view data-test="mannequin">{{ path }}</view>' },
        },
      },
    })
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('假人展示图')
    expect(wrapper.text()).toContain('old.jpg')
    expect(wrapper.findComponent({ name: 'GarmentImage' }).exists()).toBe(false)
    hide()
    wrapper.unmount()
  })
  it('displays only the current mannequin image reference after a render succeeds', async () => {
    storage['saved-outfit-render:1:8'] = 12
    const current = detail()
    current.outfit.mannequin_image_ref = 'renders/current.png'
    current.items[0].item_snapshot.image_ref = 'photos/current.jpg' as never
    mocks.detail.mockResolvedValueOnce(detail()).mockResolvedValueOnce(current)
    mocks.task.mockResolvedValue({ ...failed, status: 'succeeded', error_code: null, error_message: null, image_ref: 'renders/task-response.png' })
    const wrapper = mount(Detail, {
      ...options,
      global: {
        ...options.global,
        stubs: {
          ...options.global.stubs,
          MannequinImage: { props: ['path'], template: '<view data-test="mannequin">{{ path }}</view>' },
        },
      },
    })
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('renders/current.png')
    expect(wrapper.text()).not.toContain('renders/task-response.png')
    expect(wrapper.findAll('[data-test="mannequin"]')).toHaveLength(1)
    expect(wrapper.findComponent({ name: 'GarmentImage' }).props('path')).toBe('photos/current.jpg')
    wrapper.unmount()
  })
  it('replaces an existing mannequin image with loading when retrying', async () => {
    mocks.detail.mockImplementation(async () => {
      const current = detail()
      current.outfit.mannequin_image_ref = 'renders/current.png'
      return current
    })
    mocks.task.mockResolvedValue({ ...failed, status: 'processing', error_code: null, error_message: null })
    const wrapper = mount(Detail, {
      ...options,
      global: {
        ...options.global,
        stubs: {
          ...options.global.stubs,
          MannequinImage: { props: ['path'], template: '<view data-test="mannequin">{{ path }}</view>' },
        },
      },
    })
    load({ id: '8' })
    show()
    await flushPromises()
    expect(wrapper.find('[data-test="mannequin"]').exists()).toBe(true)
    await wrapper.findAll('button').find(item => item.text().includes('重试'))!.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="mannequin"]').exists()).toBe(false)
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
    await wrapper.findAll('button').find(item => item.text().includes('一键假人试穿'))!.trigger('click')
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('假人展示图')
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
