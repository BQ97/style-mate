import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { computed, onUnmounted, reactive, ref, watch } from 'vue'
import { garmentFixture, taxonomyFixture } from '@/test-fixtures'
import Index from './index.vue'
import Detail from './detail.vue'

const mocks = vi.hoisted(() => ({ page: vi.fn(), detail: vi.fn(), taxonomy: vi.fn(), token: { hasLogin: true, validToken: 'token' } }))
vi.mock('@/api/wardrobe', () => ({ getWardrobePage: mocks.page, getWardrobeGarment: mocks.detail }))
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.taxonomy }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))

let show: () => void
let load: (query: { id: string }) => void
const item = garmentFixture({ notes: '备注', gender: 'female', top_role: 'inner' })
const options = { global: { stubs: { 'GarmentImage': true, 'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' }, 'wd-empty': true, 'wd-cell': { props: ['title', 'value'], template: '<div>{{ title }}: {{ value }}</div>' } } } }
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find(item => item.text() === text)!

beforeEach(() => {
  vi.clearAllMocks()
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
  mocks.taxonomy.mockReset().mockResolvedValue(taxonomyFixture)
  mocks.page.mockReset().mockResolvedValue({ data: [item], current_page: 1, last_page: 1, per_page: 20, total: 1 })
  mocks.detail.mockReset().mockResolvedValue(item)
})

describe('wardrobe pages', () => {
  it('navigates from a real card and submits server filter values', async () => {
    const wrapper = mount(Index, options)
    show()
    await flushPromises()
    expect(mocks.taxonomy).toHaveBeenCalledOnce()
    await button(wrapper, '上衣').trigger('click')
    await flushPromises()
    expect(mocks.page).toHaveBeenLastCalledWith(1, 20, { category_id: 1 })
    await button(wrapper, '黑色').trigger('click')
    await flushPromises()
    await button(wrapper, '春季').trigger('click')
    await flushPromises()
    await button(wrapper, '日常').trigger('click')
    await flushPromises()
    expect(mocks.page).toHaveBeenLastCalledWith(1, 20, { category_id: 1, color_id: 2, season_id: 3, occasion_id: 5 })
    expect(wrapper.text()).not.toContain('应用筛选')
    expect(wrapper.text()).not.toContain('清除筛选')
    expect(wrapper.text()).not.toContain('全部来源')
    expect(wrapper.text()).not.toContain('手动录入')
    expect(wrapper.text()).not.toContain('识别录入')
    expect(wrapper.text()).toContain('上衣')
    expect(wrapper.text()).toContain('黑色 · 春季')
    expect(wrapper.text()).toContain('女装 · 可作内搭')
    const image = wrapper.findComponent({ name: 'GarmentImage' })
    expect(image.props('previewDisabled')).toBe(true)
    await image.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/wardrobe/detail?id=8' })
    wrapper.unmount()
  })
  it('loads the selected detail and displays not-found failures without stale data', async () => {
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    expect(mocks.detail).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('主色')
    expect(wrapper.text()).toContain('黑色')
    expect(wrapper.text()).toContain('上衣')
    expect(wrapper.text()).toContain('备注')
    expect(wrapper.findComponent({ name: 'GarmentImage' }).props('previewDisabled')).toBe(false)
    mocks.detail.mockRejectedValueOnce({ code: 404 })
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('衣物不存在或已删除')
    expect(wrapper.text()).not.toContain('主色')
    wrapper.unmount()
  })
})
