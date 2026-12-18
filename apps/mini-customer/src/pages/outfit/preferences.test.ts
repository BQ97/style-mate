import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive, ref, watch } from 'vue'
import Preferences from './preferences.vue'

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  update: vi.fn(),
  taxonomyLoad: vi.fn(),
  taxonomyReset: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
}))

vi.mock('@/api/styling', () => ({
  getPreferences: mocks.get,
  updatePreferences: mocks.update,
}))
vi.mock('@/hooks/useTaxonomy', () => ({
  useTaxonomy: () => ({
    state: { data: null, loading: false, error: '' },
    load: mocks.taxonomyLoad,
    reset: mocks.taxonomyReset,
  }),
}))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))

let load: () => void
const preferences = {
  occasion_ids: [],
  occasion_labels: [],
  styles: [],
  preferred_color_ids: [],
  preferred_color_labels: [],
  avoided_color_ids: [],
  avoided_color_labels: [],
  season_ids: [],
  season_labels: [],
  budget_max: 100,
  size_preferences: ['M'],
}
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find(item => item.text() === text)!

beforeEach(() => {
  vi.clearAllMocks()
  mocks.get.mockResolvedValue(preferences)
  mocks.update.mockResolvedValue(preferences)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('reactive', reactive)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onLoad', (callback: () => void) => {
    load = callback
  })
  vi.stubGlobal('uni', { showToast: vi.fn() })
})

describe('穿搭偏好', () => {
  it('不显示尺码和预算，并保存其他偏好字段', async () => {
    mocks.get.mockResolvedValue({ ...preferences, styles: ['minimal'] })
    const wrapper = mount(Preferences, {
      global: {
        stubs: {
          'TaxonomyMultiSelect': true,
          'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        },
      },
    })
    load()
    await flushPromises()

    expect(wrapper.text()).not.toContain('尺码')
    expect(wrapper.text()).not.toContain('预算上限')
    expect(wrapper.text()).toContain('简约')
    expect(wrapper.text()).toContain('经典')
    expect(wrapper.text()).toContain('休闲')
    expect(wrapper.text()).toContain('不限')
    expect(wrapper.find('wd-input').exists()).toBe(false)
    const setupState = (wrapper.vm.$ as unknown as {
      setupState: { toggleStyle: (value: string) => void }
    }).setupState
    setupState.toggleStyle('minimal')
    setupState.toggleStyle('classic')
    await flushPromises()
    await button(wrapper, '保存偏好').trigger('click')
    await flushPromises()

    expect(mocks.update).toHaveBeenCalledWith({
      occasion_ids: [],
      styles: ['classic'],
      preferred_color_ids: [],
      avoided_color_ids: [],
      season_ids: [],
    })
    wrapper.unmount()
  })
})
