import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { reactive, ref, watch } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { useOutfitTaskStore } from '@/store/outfit-task'
import Editor from './editor.vue'

const mocks = vi.hoisted(() => ({
  token: { hasLogin: true, validToken: 'first', ensureValidSession: () => true },
  user: { userInfo: { id: 12 }, fetchUserInfo: vi.fn() },
  getPlan: vi.fn(),
  resolve: vi.fn(),
  createOutfit: vi.fn(),
  saveOutfit: vi.fn(),
}))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => mocks.user }))
vi.mock('@/api/outfit', () => ({ getPlan: mocks.getPlan, getDailyUsage: vi.fn().mockResolvedValue({ limit: 10, used: 1, remaining: 9, resets_at: '2026-12-13T16:00:00Z' }), createOutfit: mocks.createOutfit, createPlan: vi.fn(), saveOutfit: mocks.saveOutfit }))
vi.mock('./plan', async importOriginal => ({ ...await importOriginal<typeof import('./plan')>(), resolvePlanItems: mocks.resolve }))

let show: () => void
let hide: () => void
const options = { global: { stubs: {
  'GarmentImage': true,
  'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
  'wd-input': true,
  'wd-radio-group': { template: '<div><slot /></div>' },
  'wd-radio': { template: '<button><slot /></button>' },
  'wd-loading': { template: '<div data-test="loading"><slot /></div>' },
} } }

describe('editor session recovery', () => {
  it('hides results on 401 and across accounts, then reloads the same account task', async () => {
    setActivePinia(createPinia())
    Object.assign(mocks, { token: reactive({ hasLogin: true, validToken: 'first', ensureValidSession: () => true }), user: reactive({ userInfo: { id: 12 }, fetchUserInfo: vi.fn() }) })
    vi.stubGlobal('ref', ref)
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
    const local = useOutfitTaskStore()
    local.setTaskId(4)
    const result = { task_id: 4, status: 'succeeded', result: { description: '私密说明', plan_gender: 'male', items: [{ garment_id: 1, position: 1, reason: '私密理由' }] }, error_code: null, error_message: null }
    mocks.getPlan.mockReset().mockResolvedValue(result)
    mocks.resolve.mockResolvedValue([{ id: 1, kind: 'personal', category: 'tops', color: null, image_ref: null }])
    mocks.createOutfit.mockResolvedValue({ outfit: { id: 5 } })
    mocks.saveOutfit.mockResolvedValue(undefined)
    const wrapper = mount(Editor, options)
    show()
    await flushPromises()
    expect(wrapper.text()).toContain('私密说明')
    expect(wrapper.text()).not.toContain('私密理由')
    mocks.token.hasLogin = false
    mocks.token.validToken = ''
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务状态')
    expect(wrapper.text()).not.toContain('私密说明')
    mocks.user.userInfo.id = 13
    mocks.token.validToken = 'other'
    mocks.token.hasLogin = true
    show()
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务状态')
    expect(mocks.getPlan).toHaveBeenCalledTimes(1)
    mocks.token.hasLogin = false
    mocks.user.userInfo.id = 12
    mocks.token.validToken = 'first-new'
    mocks.token.hasLogin = true
    show()
    await flushPromises()
    expect(mocks.getPlan).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('私密说明')
    hide()
    wrapper.unmount()
  })
})
