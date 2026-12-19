import { flushPromises, mount } from '@vue/test-utils'
import { computed, reactive, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { clearOutfitDraft, outfitDraft } from './draft'
import Editor from './editor.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  createOutfitGeneration: vi.fn(),
  getOutfitGeneration: vi.fn(),
  saveOutfit: vi.fn(),
  getGarmentTaxonomy: vi.fn(),
  getWardrobeItem: vi.fn(),
  requireBusinessAccess: vi.fn(),
  getOutfitSessionSnapshot: vi.fn(),
  readPlanTaskRecovery: vi.fn(),
  writePlanTaskRecovery: vi.fn(),
}))

vi.mock('@/api/outfit', () => ({
  createOutfitGeneration: mocks.createOutfitGeneration,
  getOutfitGeneration: mocks.getOutfitGeneration,
  saveOutfit: mocks.saveOutfit,
}))
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.getGarmentTaxonomy }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeItem: mocks.getWardrobeItem }))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('./session', () => ({
  getOutfitSessionSnapshot: mocks.getOutfitSessionSnapshot,
  readPlanTaskRecovery: mocks.readPlanTaskRecovery,
  writePlanTaskRecovery: mocks.writePlanTaskRecovery,
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('reactive', reactive)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload']) {
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => {
    mocks.hooks[name] = callback
  })
}

const scope = { employeeId: 1, storeId: 2, accessToken: 'token' }
const sessionKey = '1:2:token'
const taxonomy = {
  version: null,
  categories: [],
  colors: [{ id: 9, code: 'red', label: '红色' }],
  patterns: [],
  seasons: [{ id: 7, code: 'spring', label: '春季' }],
  occasions: [{ id: 5, code: 'daily', label: '日常' }],
}
const succeeded = {
  task_id: 3,
  status: 'succeeded' as const,
  is_simulated: false as const,
  outfit_id: 55,
  summary: '通勤简约',
  result: {
    outfit_id: 55,
    summary: '通勤简约',
    description: '通勤整体说明',
    plan_gender: 'male' as const,
    items: [
      { garment_id: 1, position: 1, reason: '不展示的单件理由' },
      { garment_id: 2, position: 2, reason: '另一条理由' },
    ],
  },
  error_code: null,
  error_message: null,
}
const pending = {
  task_id: 3,
  status: 'pending' as const,
  is_simulated: false as const,
  outfit_id: null,
  summary: '',
  result: null,
  error_code: null,
  error_message: null,
}

const options = {
  global: {
    stubs: {
      'scroll-view': { template: '<div><slot /></div>' },
      'GarmentImage': {
        name: 'GarmentImage',
        props: ['path', 'previewPaths'],
        template: '<div class="garment-image-stub" :data-path="path" />',
      },
      'TaxonomySingleSelect': true,
      'TaxonomyMultiSelect': true,
      'wd-button': {
        props: ['disabled', 'type'],
        template: '<button :disabled="disabled ? true : null" @click="$emit(\'click\')"><slot /></button>',
      },
      'wd-radio-group': {
        name: 'wd-radio-group',
        props: ['modelValue'],
        emits: ['update:modelValue', 'change'],
        template: '<div><slot /></div>',
      },
      'wd-radio': { template: '<button><slot /></button>' },
      'wd-loading': {
        props: ['text'],
        template: '<div data-test="loading">{{ text }}</div>',
      },
    },
  },
}

function openPage() {
  const wrapper = mount(Editor, options)
  mocks.hooks.onLoad?.({})
  mocks.hooks.onShow?.()
  return wrapper
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find(item => item.text().includes(text))!
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  clearOutfitDraft()
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.getOutfitSessionSnapshot.mockReturnValue(scope)
  mocks.readPlanTaskRecovery.mockReturnValue(null)
  mocks.getGarmentTaxonomy.mockResolvedValue(taxonomy)
  mocks.getWardrobeItem.mockImplementation(async (garmentId: number) => ({
    garment: {
      id: garmentId,
      store_id: 2,
      image_ref: `private/${garmentId}.png`,
      category: 'tops',
      category_label: '上衣',
      color: 'black',
      color_label: '黑色',
    },
  }))
  mocks.createOutfitGeneration.mockResolvedValue({ task_id: 3, status: 'pending', is_simulated: false })
  mocks.getOutfitGeneration.mockResolvedValue(succeeded)
  mocks.saveOutfit.mockResolvedValue({ outfit_id: 55, status: 'saved', summary: '通勤简约' })
})

afterEach(() => {
  mocks.hooks.onHide?.({})
  vi.useRealTimers()
})

describe('employee smart outfit editor', () => {
  it('keeps store wardrobe source, collapses conditions, auto-saves and routes both results', async () => {
    const draft = outfitDraft(sessionKey)
    draft.occasionId = 5
    draft.planGender = 'male'
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('固定从门店衣橱生成')
    expect(wrapper.text()).not.toContain('场合 *')
    expect(wrapper.text()).not.toContain('衣物来源')
    expect(wrapper.text()).not.toContain('预算上限')
    expect(wrapper.text()).not.toContain('手动选衣')
    const setupState = (wrapper.vm.$ as unknown as {
      setupState: { conditionsExpanded: boolean }
    }).setupState
    setupState.conditionsExpanded = true
    await flushPromises()
    expect(wrapper.text()).toContain('场合 *')
    expect(wrapper.text()).toContain('风格（选填）')
    expect(wrapper.text()).toContain('简约')
    expect(wrapper.text()).toContain('经典')
    expect(wrapper.text()).toContain('排除颜色')

    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    await flushPromises()

    expect(mocks.createOutfitGeneration).toHaveBeenCalledWith({
      source: 'store_wardrobe',
      occasion_id: 5,
      plan_gender: 'male',
    })
    expect(mocks.createOutfitGeneration.mock.calls[0][0]).not.toHaveProperty('garment_ids')
    expect(mocks.getOutfitGeneration).toHaveBeenCalledWith(3)
    expect(mocks.saveOutfit).toHaveBeenCalledWith(55)
    expect(mocks.writePlanTaskRecovery).toHaveBeenCalledWith(scope, expect.objectContaining({ taskId: 3, outfitId: 55 }))
    expect(wrapper.text()).toContain('智能穿搭方案')
    expect(wrapper.text()).toContain('通勤整体说明')
    expect(wrapper.text()).not.toContain('不展示的单件理由')
    expect(wrapper.text()).not.toContain('确认并保存方案')
    expect(wrapper.findAllComponents({ name: 'GarmentImage' })).toHaveLength(2)
    expect(wrapper.findAllComponents({ name: 'GarmentImage' })[0].props('previewPaths')).toEqual(['private/1.png', 'private/2.png'])

    await button(wrapper, '假人穿搭').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/outfit/detail?id=55' })
    await button(wrapper, '虚拟试穿').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/try-on/index?outfit_id=55' })
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })

  it('restores a pending task with loading, blocks duplicate submission and keeps failure retry', async () => {
    vi.useFakeTimers()
    mocks.readPlanTaskRecovery.mockReturnValue({ taskId: 3, outfitId: 0, createUncertain: false })
    mocks.getOutfitGeneration
      .mockResolvedValueOnce(pending)
      .mockResolvedValueOnce({ ...pending, status: 'failed', error_code: 'provider_error', error_message: '生成服务暂不可用' })
      .mockResolvedValueOnce(succeeded)
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('正在智能生成穿搭…')
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeDefined()
    expect(mocks.createOutfitGeneration).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(wrapper.text()).toContain('生成服务暂不可用')
    await button(wrapper, '刷新状态 / 重试查询').trigger('click')
    await flushPromises()
    await flushPromises()
    expect(mocks.getOutfitGeneration).toHaveBeenCalledTimes(3)
    expect(mocks.saveOutfit).toHaveBeenCalledWith(55)
    expect(mocks.createOutfitGeneration).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('keeps the selected plan gender when Wot radio-group emits update and change', async () => {
    outfitDraft(sessionKey).occasionId = 5
    const wrapper = openPage()
    await flushPromises()
    const setupState = (wrapper.vm.$ as unknown as {
      setupState: { conditionsExpanded: boolean }
    }).setupState
    setupState.conditionsExpanded = true
    await flushPromises()

    const group = wrapper.findComponent({ name: 'wd-radio-group' })
    group.vm.$emit('update:modelValue', 'female')
    group.vm.$emit('change', { value: 'female' })
    await flushPromises()

    expect(outfitDraft(sessionKey).planGender).toBe('female')
    expect(wrapper.findComponent({ name: 'wd-radio-group' }).props('modelValue')).toBe('female')

    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    await flushPromises()
    expect(mocks.createOutfitGeneration).toHaveBeenCalledWith({
      source: 'store_wardrobe',
      occasion_id: 5,
      plan_gender: 'female',
    })
    wrapper.unmount()
  })

  it('shows uncertain create state on network errors and clears it after checking the list', async () => {
    mocks.createOutfitGeneration.mockRejectedValue({ type: 'network', message: '网络错误' })
    const draft = outfitDraft(sessionKey)
    draft.occasionId = 5
    draft.planGender = 'male'
    vi.mocked(uni.showModal).mockImplementation((config: any) => {
      config.success?.({ confirm: true, cancel: false })
    })
    const wrapper = openPage()
    await flushPromises()
    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('网络状态不确定')
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeDefined()
    await button(wrapper, '已检查方案列表，重新生成').trigger('click')
    await flushPromises()
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })
})
