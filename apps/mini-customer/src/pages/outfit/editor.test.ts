import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { reactive, ref, watch } from 'vue'
import { taxonomyFixture } from '@/test-fixtures'
import { clearOutfitDraft, outfitDraft } from './draft'
import Editor from './editor.vue'

const mocks = vi.hoisted(() => ({
  createPlan: vi.fn(),
  getPlan: vi.fn(),
  usage: vi.fn(),
  createOutfit: vi.fn(),
  save: vi.fn(),
  resolve: vi.fn(),
  taxonomy: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
  user: { userInfo: { id: 8, gender: 'male' }, fetchUserInfo: vi.fn() },
  local: {
    ownerId: 8,
    taskId: 0,
    outfitId: 0,
    createUncertain: false,
    bind: vi.fn(),
    setTaskId: vi.fn((value: number) => { mocks.local.taskId = value }),
    setOutfitId: vi.fn((value: number) => { mocks.local.outfitId = value }),
    setCreateUncertain: vi.fn((value: boolean) => { mocks.local.createUncertain = value }),
  },
}))

vi.mock('@/api/outfit', () => ({
  createPlan: mocks.createPlan,
  getPlan: mocks.getPlan,
  getDailyUsage: mocks.usage,
  createOutfit: mocks.createOutfit,
  saveOutfit: mocks.save,
}))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
vi.mock('@/store/outfit-task', () => ({ useOutfitTaskStore: () => mocks.local }))
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.taxonomy }))
vi.mock('./plan', async importOriginal => ({
  ...await importOriginal<typeof import('./plan')>(),
  resolvePlanItems: mocks.resolve,
}))

let show: () => void
let hide: () => void
const result = {
  description: '通勤整体说明',
  plan_gender: 'male',
  items: [
    { garment_id: 1, position: 1, reason: '不展示的单件理由' },
    { garment_id: 2, position: 2, reason: '不展示的另一理由' },
  ],
}
const pending = { task_id: 3, status: 'pending', result: null, error_code: null, error_message: null }
const succeeded = { ...pending, status: 'succeeded', result }
const options = {
  global: {
    stubs: {
      'GarmentImage': true,
      'wd-button': {
        props: ['disabled'],
        template: '<button :disabled="disabled ? true : null" @click="$emit(\'click\')"><slot /></button>',
      },
      'wd-input': {
        props: ['modelValue', 'label'],
        template: '<label>{{ label }}<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)"></label>',
      },
      'wd-radio-group': { template: '<div><slot /></div>' },
      'wd-radio': { template: '<button><slot /></button>' },
      'wd-loading': {
        props: ['text'],
        template: '<div data-test="loading">{{ text }}</div>',
      },
    },
  },
}

beforeEach(() => {
  vi.clearAllMocks()
  clearOutfitDraft()
  Object.assign(mocks.local, { ownerId: 8, taskId: 0, outfitId: 0, createUncertain: false })
  Object.assign(mocks.token, { hasLogin: true, validToken: 'token' })
  Object.assign(mocks.user, { userInfo: { id: 8, gender: 'male' } })
  mocks.local.bind.mockReturnValue(true)
  mocks.resolve.mockResolvedValue([
    { id: 1, kind: 'personal', category: 'tops', top_role: 'inner', gender: 'male', color: null, image_ref: 'one.jpg' },
    { id: 2, kind: 'personal', category: 'bottoms', subcategory: 'pants', gender: 'male', color: null, image_ref: 'two.jpg' },
  ])
  mocks.taxonomy.mockReset().mockResolvedValue(taxonomyFixture)
  mocks.usage.mockResolvedValue({ limit: 10, used: 1, remaining: 9, resets_at: '2026-12-13T16:00:00Z' })
  mocks.createOutfit.mockResolvedValue({ outfit: { id: 5 } })
  mocks.save.mockResolvedValue(undefined)
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('reactive', reactive)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onLoad', vi.fn())
  vi.stubGlobal('onShow', (fn: () => void) => {
    show = fn
  })
  vi.stubGlobal('onHide', (fn: () => void) => {
    hide = fn
  })
  vi.stubGlobal('onUnload', vi.fn())
  vi.stubGlobal('uni', {
    navigateTo: vi.fn(),
    redirectTo: vi.fn(),
    showModal: vi.fn(),
    showToast: vi.fn(),
  })
})

afterEach(() => {
  hide?.()
  vi.useRealTimers()
})

function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find(item => item.text().includes(text))!
}

describe('outfit editor one-click workflow', () => {
  it('collapses conditions, uses personal wardrobe and creates one plan with automatic save', async () => {
    let release!: (value: number) => void
    mocks.createPlan.mockReturnValue(new Promise<number>((resolve) => {
      release = resolve
    }))
    mocks.getPlan.mockResolvedValue(succeeded)
    outfitDraft('token').occasionId = 5
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    expect(wrapper.text()).not.toContain('场合 *')
    expect(wrapper.text()).toContain('展开条件')
    const setupState = (wrapper.vm.$ as unknown as {
      setupState: { conditionsExpanded: boolean }
    }).setupState
    setupState.conditionsExpanded = true
    await flushPromises()
    expect(wrapper.text()).toContain('风格（选填）')
    expect(wrapper.text()).toContain('简约')
    expect(wrapper.text()).toContain('经典')
    expect(wrapper.text()).toContain('休闲')
    expect(wrapper.find('wd-input').exists()).toBe(false)
    await button(wrapper, '经典').trigger('click')
    await button(wrapper, '收起条件').trigger('click')
    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    await button(wrapper, '一键智能穿搭').trigger('click')
    expect(mocks.createPlan).toHaveBeenCalledTimes(1)
    release(3)
    await flushPromises()
    expect(mocks.createPlan).toHaveBeenCalledWith({
      source: 'personal_wardrobe',
      occasion_id: 5,
      plan_gender: 'male',
      style: 'classic',
    })
    expect(mocks.createOutfit).toHaveBeenCalledTimes(1)
    expect(mocks.save).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('智能穿搭方案')
    expect(wrapper.text()).toContain('通勤整体说明')
    expect(wrapper.text()).not.toContain('不展示的单件理由')
    expect(wrapper.text()).toContain('假人穿搭')
    expect(wrapper.text()).toContain('虚拟试穿')
    expect(button(wrapper, '一键智能穿搭').exists()).toBe(true)
    mocks.createPlan.mockResolvedValue(4)
    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    expect(mocks.createPlan).toHaveBeenCalledTimes(2)
    await button(wrapper, '假人穿搭').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/outfit/saved-detail?id=5' })
    await button(wrapper, '虚拟试穿').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/try-on/index?outfit_id=5' })
    wrapper.unmount()
  })

  it('shows pending, failed and retry states without duplicating a plan', async () => {
    vi.useFakeTimers()
    mocks.local.taskId = 3
    mocks.getPlan
      .mockResolvedValueOnce(pending)
      .mockResolvedValueOnce({ ...pending, status: 'failed', error_code: 'task_failed', error_message: '生成失败' })
      .mockResolvedValueOnce(succeeded)
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).not.toContain('任务状态')
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeDefined()
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(wrapper.text()).toContain('生成失败')
    await button(wrapper, '刷新状态 / 重试查询').trigger('click')
    await flushPromises()
    expect(mocks.getPlan).toHaveBeenCalledTimes(3)
    expect(mocks.createPlan).not.toHaveBeenCalled()
    expect(mocks.createOutfit).toHaveBeenCalledTimes(1)
    wrapper.unmount()
  })

  it('blocks uncertain network creation until the user confirms the list was checked', async () => {
    mocks.createPlan.mockRejectedValue({ type: 'network', message: '网络错误' })
    outfitDraft('token').occasionId = 5
    vi.mocked(uni.showModal).mockImplementation((options) => {
      options.success?.({ confirm: true, cancel: false })
    })
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await button(wrapper, '一键智能穿搭').trigger('click')
    await flushPromises()
    expect(mocks.local.createUncertain).toBe(true)
    expect(wrapper.text()).toContain('网络状态不确定')
    expect(button(wrapper, '一键智能穿搭').attributes('disabled')).toBeDefined()
    await button(wrapper, '已检查方案列表，重新生成').trigger('click')
    await flushPromises()
    expect(mocks.local.createUncertain).toBe(false)
    wrapper.unmount()
  })
})
