import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { computed, onUnmounted, reactive, ref, watch } from 'vue'
import Index from './index.vue'
import Detail from './detail.vue'

const mocks = vi.hoisted(() => ({ page: vi.fn(), detail: vi.fn(), token: { hasLogin: true, validToken: 'token' } }))
vi.mock('@/api/wardrobe', () => ({ getWardrobePage: mocks.page, getWardrobeGarment: mocks.detail }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))

let show: () => void
let load: (query: { id: string }) => void
const item = { id: 8, customer_id: 1, store_id: null, image_ref: null, category: 'tops', subcategory: null, color: 'black', secondary_color: null, pattern: null, seasons: ['spring'], occasions: ['daily'], source: 'manual', notes: '备注' }
const options = { global: { stubs: { 'GarmentImage': true, 'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' }, 'wd-empty': true, 'wd-cell': { props: ['title', 'value'], template: '<div>{{ title }}: {{ value }}</div>' } } } }

beforeEach(() => {
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('reactive', reactive)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onUnmounted', onUnmounted)
  vi.stubGlobal('onShow', (callback: () => void) => {
    show = callback
  })
  vi.stubGlobal('onLoad', (callback: typeof load) => {
    load = callback
  })
  vi.stubGlobal('onReachBottom', vi.fn())
  vi.stubGlobal('onPullDownRefresh', vi.fn())
  mocks.token.hasLogin = true
  mocks.token.validToken = 'token'
  mocks.page.mockReset().mockResolvedValue({ data: [item], current_page: 1, last_page: 1, per_page: 20, total: 1 })
  mocks.detail.mockReset().mockResolvedValue(item)
})

describe('wardrobe pages', () => {
  it('navigates from a real card and submits server filter values', async () => {
    const wrapper = mount(Index, options)
    show()
    await flushPromises()
    await wrapper.findAll('input')[0].setValue('tops')
    const buttons = wrapper.findAll('button')
    await buttons[0].trigger('click')
    await flushPromises()
    expect(mocks.page).toHaveBeenLastCalledWith(1, 20, { category: 'tops' })
    const card = wrapper.findComponent({ name: 'GarmentImage' }).element.parentElement?.parentElement
    expect(card).toBeTruthy()
    card!.click()
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/wardrobe/detail?id=8' })
    wrapper.unmount()
  })
  it('loads the selected detail and displays not-found failures without stale data', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(mocks.detail).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('备注')
    mocks.detail.mockRejectedValueOnce({ code: 404 })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('衣物不存在或已删除')
    expect(wrapper.text()).not.toContain('主色')
    wrapper.unmount()
  })
})
