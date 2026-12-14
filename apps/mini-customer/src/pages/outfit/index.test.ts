import { beforeEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { ref, watch } from 'vue'
import Index from './index.vue'

const mocks = vi.hoisted(() => ({
  list: vi.fn(),
  get: vi.fn(),
  save: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
}))
vi.mock('@/api/outfit', () => ({ listOutfits: mocks.list, getOutfit: mocks.get, saveOutfit: mocks.save }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
let show: () => void
const outfit = { id: 8, status: 'saved', title: null, description: '通勤', conditions: null }
const options = { global: { stubs: { 'GarmentImage': true, 'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' } } } }
beforeEach(() => {
  vi.clearAllMocks()
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onShow', (fn: () => void) => {
    show = fn
  })
  vi.stubGlobal('onReachBottom', vi.fn())
  mocks.list.mockResolvedValue({ data: [outfit], lastPage: 1 })
  mocks.get.mockResolvedValue({ outfit, items: [] })
})
it('opens only saved outfit details in try-on and offers a general entry', async () => {
  const wrapper = mount(Index, options)
  show()
  await flushPromises()
  await wrapper.findAll('view').find(v => v.text().includes('通勤') && v.attributes('class')?.includes('rounded'))!.trigger('click')
  await flushPromises()
  await wrapper.findAll('button').find(b => b.text().includes('试穿此方案'))!.trigger('click')
  expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/try-on/index?outfit_id=8' })
  await wrapper.findAll('button').find(b => b.text() === '假人图与方案详情')!.trigger('click')
  expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/outfit/saved-detail?id=8' })
  await wrapper.findAll('button').find(b => b.text() === '虚拟试穿')!.trigger('click')
  expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/try-on/index' })
  wrapper.unmount()
})
it('allows saving an image-free draft without offering a saved-only detail link', async () => {
  mocks.list.mockResolvedValue({ data: [{ ...outfit, status: 'draft' }], lastPage: 1 })
  mocks.get.mockResolvedValue({ outfit: { ...outfit, status: 'draft' }, items: [{ garment_id: 3, position: 1, item_snapshot: { id: 3, category: 'tops', color: null, image_ref: null } }] })
  mocks.save.mockResolvedValue(undefined)
  const wrapper = mount(Index, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(b => b.text() === '草稿')!.trigger('click')
  await flushPromises()
  expect(mocks.list).toHaveBeenLastCalledWith(1, 'draft')
  await wrapper.findAll('view').find(v => v.text().includes('通勤') && v.attributes('class')?.includes('rounded'))!.trigger('click')
  await flushPromises()
  expect(wrapper.text()).not.toContain('假人图与方案详情')
  await wrapper.findAll('button').find(b => b.text() === '保存草稿')!.trigger('click')
  await flushPromises()
  expect(mocks.save).toHaveBeenCalledWith(8)
  wrapper.unmount()
})
