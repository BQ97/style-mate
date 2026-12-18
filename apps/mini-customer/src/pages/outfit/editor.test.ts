import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { reactive, ref, watch } from 'vue'
import { taxonomyFixture } from '@/test-fixtures'
import { clearOutfitDraft } from './draft'
import Editor from './editor.vue'

const mocks = vi.hoisted(() => ({
  createPlan: vi.fn(),
  getPlan: vi.fn(),
  usage: vi.fn(),
  createOutfit: vi.fn(),
  save: vi.fn(),
  validate: vi.fn(),
  resolve: vi.fn(),
  taxonomy: vi.fn(),
  token: { hasLogin: true, validToken: 'token', ensureValidSession: () => true },
  user: { userInfo: { id: 8 }, fetchUserInfo: vi.fn() },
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
vi.mock('@/api/outfit', () => ({ createPlan: mocks.createPlan, getPlan: mocks.getPlan, getDailyUsage: mocks.usage, createOutfit: mocks.createOutfit, saveOutfit: mocks.save }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
vi.mock('@/store/outfit-task', () => ({ useOutfitTaskStore: () => mocks.local }))
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.taxonomy }))
vi.mock('./plan', async importOriginal => ({ ...await importOriginal<typeof import('./plan')>(), resolvePlanItems: mocks.resolve }))
vi.mock('./draft', async importOriginal => ({ ...await importOriginal<typeof import('./draft')>(), validateSelection: mocks.validate }))
let show: () => void
let hide: () => void
const result = { description: '通勤', plan_gender: 'male', items: [{ garment_id: 1, position: 1, reason: '简洁' }, { garment_id: 2, position: 2, reason: '协调' }] }
const pending = { task_id: 3, status: 'pending', result: null, error_code: null, error_message: null }
const succeeded = { ...pending, status: 'succeeded', result }
const options = { global: { stubs: {
  'GarmentImage': true,
  'wd-button': { props: ['disabled'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
  'wd-input': { props: ['modelValue', 'label'], template: '<label>{{ label }}<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)"></label>' },
} } }
beforeEach(() => {
  vi.clearAllMocks()
  clearOutfitDraft()
  Object.assign(mocks.local, { ownerId: 8, taskId: 0, outfitId: 0, createUncertain: false })
  Object.assign(mocks.token, { hasLogin: true, validToken: 'token' })
  Object.assign(mocks.user, { userInfo: { id: 8, gender: 'male' } })
  mocks.local.bind.mockReturnValue(true)
  mocks.validate.mockResolvedValue(0)
  mocks.resolve.mockResolvedValue([
    { id: 1, kind: 'personal', category: 'tops', top_role: 'inner', gender: 'male', color: null, image_ref: null },
    { id: 2, kind: 'personal', category: 'bottoms', subcategory: 'pants', gender: 'male', color: null, image_ref: null },
  ])
  mocks.taxonomy.mockReset().mockResolvedValue(taxonomyFixture)
  mocks.usage.mockResolvedValue({ limit: 10, used: 1, remaining: 9, resets_at: '2026-12-13T16:00:00Z' })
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
})
afterEach(() => {
  hide?.()
  vi.useRealTimers()
})
function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find(b => b.text().includes(text))!
}
async function chooseOccasion(wrapper: ReturnType<typeof mount>) {
  await button(wrapper, '日常').trigger('click')
}
describe('outfit editor task workflow', () => {
  it('revalidates before submitting, blocks duplicate clicks and saves only one draft', async () => {
    let release!: (value: number) => void
    mocks.validate.mockReturnValue(new Promise<number>((resolve) => {
      release = resolve
    }))
    mocks.createPlan.mockResolvedValue(3)
    mocks.getPlan.mockResolvedValue(succeeded)
    mocks.createOutfit.mockResolvedValue({ outfit: { id: 5 } })
    mocks.save.mockResolvedValue(undefined)
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await chooseOccasion(wrapper)
    await wrapper.find('input').setValue('work')
    await button(wrapper, '生成文字方案').trigger('click')
    await button(wrapper, '生成文字方案').trigger('click')
    expect(mocks.validate).toHaveBeenCalledTimes(1)
    expect(mocks.createPlan).not.toHaveBeenCalled()
    release(0)
    await flushPromises()
    expect(mocks.createPlan).toHaveBeenCalledWith({ source: 'personal_wardrobe', occasion_id: 5, style: 'work', plan_gender: 'male' })
    expect(wrapper.text()).toContain('简洁')
    await button(wrapper, '确认并保存方案').trigger('click')
    await flushPromises()
    await button(wrapper, '确认并保存方案').trigger('click')
    await flushPromises()
    expect(mocks.createOutfit).toHaveBeenCalledTimes(1)
    expect(mocks.save).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })
  it('restores a local pending task, polls and does not display unverified results', async () => {
    vi.useFakeTimers()
    mocks.local.taskId = 3
    mocks.getPlan.mockResolvedValueOnce(pending).mockResolvedValueOnce(succeeded)
    mocks.resolve.mockRejectedValueOnce(new Error('衣物已失效'))
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('排队中')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(mocks.getPlan).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('衣物已失效')
    expect(wrapper.text()).not.toContain('简洁')
    wrapper.unmount()
  })
  it('does not send a plan after removed candidates', async () => {
    mocks.validate.mockResolvedValue(1)
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await chooseOccasion(wrapper)
    await wrapper.find('input').setValue('work')
    await button(wrapper, '生成文字方案').trigger('click')
    await flushPromises()
    expect(mocks.createPlan).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('已移除 1 件')
    wrapper.unmount()
  })
  it('shows server quota rejection and refreshes usage', async () => {
    mocks.createPlan.mockRejectedValue({ code: 429, message: '今日免费次数已用完' })
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await chooseOccasion(wrapper)
    await wrapper.find('input').setValue('work')
    await button(wrapper, '生成文字方案').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('今日免费次数已用完')
    expect(mocks.usage).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })
  it('retains the task ID if the response arrives after the page is hidden', async () => {
    let release!: (id: number) => void
    mocks.createPlan.mockReturnValue(new Promise<number>((resolve) => {
      release = resolve
    }))
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await chooseOccasion(wrapper)
    await wrapper.find('input').setValue('work')
    await button(wrapper, '生成文字方案').trigger('click')
    await flushPromises()
    hide()
    release(3)
    await flushPromises()
    expect(mocks.local.taskId).toBe(3)
    expect(mocks.getPlan).not.toHaveBeenCalled()
    wrapper.unmount()
  })
  it('blocks duplicate draft creation when its response is lost', async () => {
    mocks.local.taskId = 3
    mocks.getPlan.mockResolvedValue(succeeded)
    mocks.createOutfit.mockRejectedValue({ type: 'network', message: '网络错误' })
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    await button(wrapper, '确认并保存方案').trigger('click')
    await flushPromises()
    expect(mocks.local.createUncertain).toBe(true)
    expect(mocks.save).not.toHaveBeenCalled()
    await button(wrapper, '确认并保存方案').trigger('click')
    expect(mocks.createOutfit).toHaveBeenCalledTimes(1)
    wrapper.unmount()
  })
  it('allows a complete four-piece female outfit and blocks an invalid outerwear-only result', async () => {
    const fourPieceResult = {
      description: '完整叠穿',
      plan_gender: 'female',
      items: [1, 2, 3, 4].map((garment_id, index) => ({ garment_id, position: index + 1, reason: '搭配' })),
    }
    const fourPieces = [
      { id: 1, kind: 'personal', category: 'tops', top_role: 'inner', gender: 'female', color: null, image_ref: null },
      { id: 2, kind: 'personal', category: 'outerwear', top_role: 'outer', gender: 'female', color: null, image_ref: null },
      { id: 3, kind: 'personal', category: 'bottoms', subcategory: 'skirt', gender: 'female', color: null, image_ref: null },
      { id: 4, kind: 'personal', category: 'accessories', subcategory: 'hosiery', gender: 'female', color: null, image_ref: null },
    ]
    mocks.local.taskId = 3
    mocks.getPlan.mockResolvedValue({ ...pending, status: 'succeeded', result: fourPieceResult })
    mocks.resolve.mockResolvedValue(fourPieces)
    mocks.createOutfit.mockResolvedValue({ outfit: { id: 5 } })
    mocks.save.mockResolvedValue(undefined)
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    expect(button(wrapper, '确认并保存方案').attributes('disabled')).toBeUndefined()
    await button(wrapper, '确认并保存方案').trigger('click')
    await flushPromises()
    expect(mocks.createOutfit).toHaveBeenCalledTimes(1)
    wrapper.unmount()

    vi.clearAllMocks()
    Object.assign(mocks.local, { ownerId: 8, taskId: 3, outfitId: 0, createUncertain: false })
    mocks.local.bind.mockReturnValue(true)
    mocks.getPlan.mockResolvedValue({ ...pending, status: 'succeeded', result })
    mocks.resolve.mockResolvedValue([
      { id: 1, kind: 'personal', category: 'outerwear', top_role: 'outer', gender: 'male', color: null, image_ref: null },
      { id: 2, kind: 'personal', category: 'bottoms', subcategory: 'pants', gender: 'male', color: null, image_ref: null },
    ])
    const invalid = mount(Editor, options)
    show()
    await flushPromises()
    expect(invalid.text()).toContain('外套不能单独成套')
    expect(button(invalid, '确认并保存方案').attributes('disabled')).toBeDefined()
    await button(invalid, '确认并保存方案').trigger('click')
    await flushPromises()
    expect(mocks.createOutfit).not.toHaveBeenCalled()
    invalid.unmount()
  })
})
