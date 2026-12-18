import { flushPromises, mount } from '@vue/test-utils'
import { computed, defineComponent, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './result.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  scope: null as { value: { employeeId: number, storeId: number, accessToken: string } | null } | null,
  getOutfitGeneration: vi.fn(),
  getStoreGarment: vi.fn(),
  createOutfitDraft: vi.fn(),
  saveOutfit: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/outfit', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/api/outfit')>()
  return {
    ...actual,
    getOutfitGeneration: mocks.getOutfitGeneration,
    getStoreGarment: mocks.getStoreGarment,
    createOutfitDraft: mocks.createOutfitDraft,
    saveOutfit: mocks.saveOutfit,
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
  mocks.createOutfitDraft.mockResolvedValue({ outfit: { id: 71 } })
  mocks.saveOutfit.mockResolvedValue({ outfit_id: 71, status: 'saved' })
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

describe('outfit result presentation', () => {
  it('saves without customer details and navigates by outfit_id when no service_id is returned', async () => {
    mocks.saveOutfit.mockResolvedValueOnce({ outfit_id: 88, status: 'saved' })
    mocks.getOutfitGeneration.mockResolvedValue({
      task_id: 9,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '基础搭配',
        plan_gender: 'male',
        items: [
          { garment_id: 31, position: 0, reason: '单穿上衣' },
          { garment_id: 32, position: 1, reason: '长裤' },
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
        category: garmentId === 31 ? 'tops' : 'bottoms',
        subcategory: garmentId === 32 ? 'pants' : null,
        gender: 'male',
        top_role: garmentId === 31 ? 'base' : null,
        source: 'manual',
        sale_status: null,
      },
    }))

    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.save-button').trigger('click')
    await flushPromises()

    expect(mocks.createOutfitDraft).toHaveBeenCalledWith(expect.objectContaining({
      description: '基础搭配',
      plan_gender: 'male',
      items: [{ garment_id: 31, position: 0 }, { garment_id: 32, position: 1 }],
    }))
    const createInput = mocks.createOutfitDraft.mock.calls[0][0]
    expect(createInput).not.toHaveProperty('customer_name')
    expect(createInput).not.toHaveProperty('customer_phone')
    expect(mocks.saveOutfit).toHaveBeenCalledWith(71)
    expect(uni.redirectTo).toHaveBeenCalledWith({ url: '/pages/outfit/detail?id=88' })
    wrapper.unmount()
  })

  it('reuses a created draft after save failure and locks duplicate submissions', async () => {
    mocks.getOutfitGeneration.mockResolvedValue({
      task_id: 9,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '基础搭配',
        plan_gender: 'male',
        items: [
          { garment_id: 31, position: 0, reason: '单穿上衣' },
          { garment_id: 32, position: 1, reason: '长裤' },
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
        category: garmentId === 31 ? 'tops' : 'bottoms',
        subcategory: garmentId === 32 ? 'pants' : null,
        gender: 'male',
        top_role: garmentId === 31 ? 'base' : null,
        source: 'manual',
        sale_status: null,
      },
    }))
    let rejectSave: (error: Error) => void = () => {}
    mocks.saveOutfit.mockImplementationOnce(() => new Promise((_, reject) => {
      rejectSave = reject
    }))

    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.save-button').trigger('click')
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    await wrapper.find('.save-button').trigger('click')
    expect(mocks.createOutfitDraft).toHaveBeenCalledTimes(1)
    expect(mocks.saveOutfit).toHaveBeenCalledTimes(1)

    rejectSave(new Error('保存失败'))
    await flushPromises()
    expect(uni.showToast).toHaveBeenCalledWith({ title: '保存失败', icon: 'none' })
    await wrapper.find('.save-button').trigger('click')
    await flushPromises()
    expect(mocks.createOutfitDraft).toHaveBeenCalledTimes(1)
    expect(mocks.saveOutfit).toHaveBeenCalledTimes(2)
    expect(uni.redirectTo).toHaveBeenCalledWith({ url: '/pages/outfit/detail?id=71' })
    wrapper.unmount()
  })

  it('keeps polling pending tasks and offers a retry path after a real task failure', async () => {
    mocks.getOutfitGeneration.mockResolvedValueOnce({
      task_id: 9,
      status: 'processing',
      is_simulated: false,
      result: null,
      error_code: null,
      error_message: null,
    })
    const processing = openPage()
    await flushPromises()
    expect(mocks.getOutfitGeneration).toHaveBeenCalledWith(9)
    expect(processing.text()).toContain('正在等待方案结果')
    expect(processing.find('.save-button').exists()).toBe(false)
    processing.unmount()

    mocks.getOutfitGeneration.mockResolvedValueOnce({
      task_id: 9,
      status: 'failed',
      is_simulated: false,
      result: null,
      error_code: 'PLAN_UNAVAILABLE',
      error_message: '方案服务暂不可用',
    })
    const failed = openPage()
    await flushPromises()
    expect(failed.text()).toContain('方案服务暂不可用')
    expect(failed.text()).toContain('返回调整条件后重试')
    await failed.find('.retry-button').trigger('click')
    expect(uni.navigateBack).toHaveBeenCalled()
    failed.unmount()
  })

  it('rejects results whose requested garment was removed or belongs to another store', async () => {
    mocks.getOutfitGeneration.mockResolvedValue({
      task_id: 9,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '基础搭配',
        plan_gender: 'male',
        items: [
          { garment_id: 31, position: 1, reason: '单穿上衣' },
          { garment_id: 32, position: 2, reason: '长裤' },
        ],
      },
      error_code: null,
      error_message: null,
    })
    mocks.getStoreGarment.mockImplementation(async (garmentId: number) => ({
      garment: {
        id: garmentId,
        store_id: garmentId === 31 ? 2 : 99,
        image_ref: `private/${garmentId}.png`,
        category: garmentId === 31 ? 'tops' : 'bottoms',
        subcategory: garmentId === 32 ? 'pants' : null,
        gender: 'male',
        top_role: garmentId === 31 ? 'base' : null,
        source: 'manual',
        sale_status: null,
      },
    }))

    const wrapper = openPage()
    await flushPromises()
    expect(wrapper.text()).toContain('方案中包含非当前门店衣物')
    expect(wrapper.find('.save-button').exists()).toBe(false)
    wrapper.unmount()
  })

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

  it('blocks a server result that violates explicit top-role composition rules', async () => {
    mocks.getOutfitGeneration.mockResolvedValue({
      task_id: 9,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '外套与长裤',
        plan_gender: 'male',
        items: [
          { garment_id: 21, position: 1, reason: '外套' },
          { garment_id: 22, position: 2, reason: '裤子' },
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
        category: garmentId === 21 ? 'outerwear' : 'bottoms',
        subcategory: garmentId === 22 ? 'pants' : null,
        gender: 'male',
        top_role: garmentId === 21 ? 'outer' : null,
        source: 'manual',
        sale_status: null,
      },
    }))

    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('组合规则')
    expect(wrapper.text()).not.toContain('确认并保存方案')
  })
})
