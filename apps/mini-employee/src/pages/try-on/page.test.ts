import { flushPromises, mount } from '@vue/test-utils'
import { computed, nextTick, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  scope: null as { value: { employeeId: number, storeId: number, accessToken: string } | null } | null,
  listOutfits: vi.fn(),
  getOutfit: vi.fn(),
  listStoreGarments: vi.fn(),
  listTryOnTasks: vi.fn(),
  getTryOnTask: vi.fn(),
  deleteTryOnTask: vi.fn(),
  fetchPrivateImage: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))
vi.mock('@/api/outfit', () => mocks)
vi.mock('@/api/try-on', () => mocks)
vi.mock('@/api/images', () => mocks)
vi.mock('@/router/access', () => mocks)
vi.mock('@/pages/outfit/session', () => ({
  getOutfitSessionSnapshot: () => mocks.scope?.value,
  isSameOutfitSession: (scope: { employeeId: number, storeId: number, accessToken: string }) =>
    scope.employeeId === mocks.scope?.value?.employeeId
    && scope.storeId === mocks.scope?.value?.storeId
    && scope.accessToken === mocks.scope?.value?.accessToken,
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload'])
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => { mocks.hooks[name] = callback })

const page = { current_page: 1, last_page: 1, data: [] }
const pending = { task_id: 8, status: 'pending', is_simulated: false, outfit_id: null, error_code: null, error_message: null }

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: { 'wd-button': { template: `<button :disabled="$attrs.disabled" @click="$emit('click')"><slot /></button>` } },
    },
  })
  mocks.hooks.onLoad({})
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.scope = ref({ employeeId: 1, storeId: 2, accessToken: 'token' })
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.listOutfits.mockResolvedValue(page)
  mocks.listStoreGarments.mockResolvedValue(page)
  mocks.listTryOnTasks.mockResolvedValue(page)
})

afterEach(() => vi.useRealTimers())

describe('try-on privacy gate and history', () => {
  it('keeps creating and uploading disabled while allowing selection from real saved outfits', async () => {
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('✓ 真实方案')
    const button = wrapper.findAll('button').find(item => item.text().includes('开始试穿'))
    expect(button?.attributes('disabled')).toBeDefined()
    expect(uni.uploadFile).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('rejects a late history response after an identity or store change', async () => {
    let resolve!: (value: unknown) => void
    mocks.listTryOnTasks.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = openPage()
    mocks.scope!.value = { employeeId: 3, storeId: 2, accessToken: 'other' }
    resolve({ ...page, data: [pending] })
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务 #8')
    wrapper.unmount()
  })

  it('polls a selected task and stops when the page is hidden', async () => {
    vi.useFakeTimers()
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row text').trigger('click')
    await flushPromises()
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(2000)
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(2)
    mocks.hooks.onHide()
    await nextTick()
    await vi.advanceTimersByTimeAsync(4000)
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).not.toContain('任务 #8')
    wrapper.unmount()
  })

  it('reports a polling timeout without claiming the server task failed', async () => {
    vi.useFakeTimers()
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row text').trigger('click')
    await flushPromises()
    await vi.advanceTimersByTimeAsync(240000)
    expect(wrapper.text()).toContain('查询等待超时；任务可能仍在运行')
    expect(wrapper.text()).toContain('重新查询')
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(120)
    wrapper.unmount()
  })

  it('only allows four distinct current-store garments with image references', async () => {
    mocks.listStoreGarments.mockResolvedValue({
      ...page,
      data: [
        ...[1, 2, 3, 4, 5].map(id => ({ id, store_id: 2, category: `衣物${id}`, color: null, image_ref: `image${id}` })),
        { id: 6, store_id: 2, category: '缺图', image_ref: null },
        { id: 7, store_id: 3, category: '跨店', image_ref: 'private' },
      ],
    })
    mocks.fetchPrivateImage.mockResolvedValue('data:image/png;base64,abc')
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('.mode-row text')[1].trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('跨店')
    const items = wrapper.findAll('.item')
    for (const item of items.slice(0, 5))
      await item.trigger('click')
    expect(wrapper.text()).toContain('已选 4 / 4 件')
    expect(wrapper.text()).toContain('一次最多选择 4 件衣物')
    await items[0].trigger('click')
    await items[5].trigger('click')
    expect(wrapper.text()).toContain('此衣物没有原图')
    expect(wrapper.text()).toContain('已选 3 / 4 件')
    wrapper.unmount()
  })

  it('requires confirmation and does not delete after the employee or store changes', async () => {
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row button').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]
    mocks.scope!.value = { employeeId: 1, storeId: 3, accessToken: 'token' }
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.deleteTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('deletes only after confirmation and refreshes the history', async () => {
    mocks.listTryOnTasks.mockResolvedValueOnce({ ...page, data: [pending] }).mockResolvedValueOnce(page)
    mocks.deleteTryOnTask.mockResolvedValue(undefined)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row button').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.deleteTryOnTask).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('暂无任务')
    wrapper.unmount()
  })
})
