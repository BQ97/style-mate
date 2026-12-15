import { flushPromises, mount } from '@vue/test-utils'
import { computed, defineComponent, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './result.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  scope: null as { value: { employeeId: number, storeId: number, accessToken: string } | null } | null,
  getOutfitGeneration: vi.fn(),
  getStoreGarment: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/outfit', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/api/outfit')>()
  return {
    ...actual,
    getOutfitGeneration: mocks.getOutfitGeneration,
    getStoreGarment: mocks.getStoreGarment,
  }
})

vi.mock('@/router/access', () => ({
  requireBusinessAccess: mocks.requireBusinessAccess,
}))

vi.mock('./session', async (importOriginal) => {
  const actual = await importOriginal<typeof import('./session')>()
  return {
    ...actual,
    getOutfitSessionSnapshot: () => mocks.scope?.value,
    getOutfitIdentityKey: () => '1:2:1',
    isSameOutfitSession: (expected: { employeeId: number, storeId: number, accessToken: string }) =>
      expected.employeeId === mocks.scope?.value?.employeeId
      && expected.storeId === mocks.scope?.value?.storeId
      && expected.accessToken === mocks.scope?.value?.accessToken,
  }
})

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload']) {
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => {
    mocks.hooks[name] = callback
  })
}

const GarmentImageStub = defineComponent({
  name: 'GarmentImage',
  props: { path: { type: String, default: null } },
  template: '<div class="garment-image-stub" />',
})

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'GarmentImage': GarmentImageStub,
        'wd-button': { template: '<button><slot /></button>' },
      },
    },
  })
  mocks.hooks.onLoad({ taskId: '9' })
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.scope = ref({ employeeId: 1, storeId: 2, accessToken: 'token' })
  mocks.requireBusinessAccess.mockReturnValue(true)
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

describe('outfit result presentation', () => {
  it('shows each garment original image and its actual wearing role', async () => {
    mocks.getOutfitGeneration.mockResolvedValue({
      task_id: 9,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '四件套通勤方案',
        plan_gender: 'female',
        items: [
          { garment_id: 11, position: 1, reason: '内搭' },
          { garment_id: 12, position: 2, reason: '外套' },
          { garment_id: 13, position: 3, reason: '半身裙' },
          { garment_id: 14, position: 4, reason: '丝袜' },
        ],
      },
      error_code: null,
      error_message: null,
    })
    mocks.getStoreGarment.mockImplementation(async (garmentId: number) => ({
      garment: {
        id: garmentId,
        store_id: 2,
        image_ref: `private/${garmentId}.png`,
        category: garmentId === 11 ? 'tops' : garmentId === 12 ? 'outerwear' : garmentId === 13 ? 'bottoms' : 'accessories',
        subcategory: garmentId === 13 ? 'skirt' : garmentId === 14 ? 'stockings' : null,
        color: '黑色',
        gender: 'female',
        top_role: garmentId === 11 ? 'both' : garmentId === 12 ? 'outer' : null,
        source: 'manual',
        sale_status: null,
      },
    }))

    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('本次穿着角色：内搭')
    expect(wrapper.text()).toContain('本次穿着角色：外套')
    const images = wrapper.findAllComponents(GarmentImageStub)
    expect(images).toHaveLength(4)
    expect(images.map(image => image.props('path'))).toEqual([
      'private/11.png',
      'private/12.png',
      'private/13.png',
      'private/14.png',
    ])
  })
})
