import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, expect, it, vi } from 'vitest'
import { computed, reactive, ref, watch } from 'vue'
import Profile from './profile.vue'

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  token: { validToken: '', ensureValidSession: (): boolean => false },
  user: { userInfo: null as null | Record<string, unknown>, fetchUserInfo: async () => ({}), getProfileRevision: (): number => 0, setUserInfoIfCurrent: (): boolean => false },
}))
vi.mock('@/api/customer', () => ({ updateCustomerProfile: mocks.update }))
vi.mock('@/store', () => ({ useTokenStore: () => mocks.token, useUserStore: () => mocks.user }))
let show: () => void

beforeEach(() => {
  vi.clearAllMocks()
  mocks.token = reactive({ validToken: 'token', ensureValidSession: () => true })
  mocks.user = reactive({
    userInfo: { id: 1, name: '姓名', nickname: '昵称', mobile: '123', gender: null },
    fetchUserInfo: vi.fn().mockResolvedValue({ id: 1, name: '姓名', nickname: '昵称', mobile: '123', gender: null }),
    getProfileRevision: () => 3,
    setUserInfoIfCurrent: vi.fn().mockReturnValue(true),
  })
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('uni', { showToast: vi.fn(), navigateBack: vi.fn() })
})

it('keeps profile editing on its own page and saves changes', async () => {
  mocks.update.mockResolvedValue({ customer: { name: '姓名', nickname: '昵称' } })
  const wrapper = mount(Profile, { global: { stubs: {
    'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
    'wd-input': { template: '<input />' },
    'wd-cell': true,
  } } })
  show()
  await flushPromises()
  expect(wrapper.findAll('input')).toHaveLength(2)
  await wrapper.findAll('button').find(button => button.text() === '保存资料')!.trigger('click')
  await flushPromises()
  expect(mocks.update).toHaveBeenCalledWith({ name: '姓名', nickname: '昵称', gender: null })
  expect(uni.navigateBack).toHaveBeenCalledOnce()
})

it('saves the account gender used as the default outfit type', async () => {
  mocks.update.mockResolvedValue({ customer: { id: 1, name: '姓名', nickname: '昵称', gender: 'female' } })
  const wrapper = mount(Profile, { global: { stubs: {
    'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
    'wd-input': { template: '<input />' },
    'wd-cell': true,
  } } })
  show()
  await flushPromises()

  await wrapper.findAll('button').find(button => button.text() === '女')!.trigger('click')
  await wrapper.findAll('button').find(button => button.text() === '保存资料')!.trigger('click')
  await flushPromises()

  expect(mocks.update).toHaveBeenCalledWith({ name: '姓名', nickname: '昵称', gender: 'female' })
  expect(mocks.user.setUserInfoIfCurrent).toHaveBeenCalledWith(expect.objectContaining({ gender: 'female' }), 3)
  expect(uni.navigateBack).toHaveBeenCalledOnce()
})
