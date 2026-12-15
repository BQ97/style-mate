import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, expect, it, vi } from 'vitest'
import { computed, reactive, ref, watch } from 'vue'
import Me from './me.vue'

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  token: { hasLogin: false, validToken: '', ensureValidSession: (): boolean => false },
  user: {
    userInfo: { id: 0, name: '', nickname: '', mobile: '' },
    fetchUserInfo: vi.fn(),
    getProfileRevision: (): number => 0,
    setUserInfoIfCurrent: vi.fn(),
  },
}))
vi.mock('@/api/customer', () => ({ updateCustomerProfile: mocks.update }))
vi.mock('@/store', () => ({ useTokenStore: () => mocks.token, useUserStore: () => mocks.user }))
let show: () => void
beforeEach(() => {
  vi.clearAllMocks()
  mocks.token = reactive({ hasLogin: true, validToken: 'one', ensureValidSession: () => true })
  mocks.user = reactive({
    userInfo: { id: 1, name: '姓名', nickname: '昵称', mobile: '123' },
    fetchUserInfo: vi.fn().mockResolvedValue({ id: 1, name: '姓名', nickname: '昵称', mobile: '123' }),
    getProfileRevision: () => 1,
    setUserInfoIfCurrent: vi.fn().mockReturnValue(true),
  })
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('uni', { navigateTo: vi.fn(), showToast: vi.fn() })
})

it('保留资料编辑，并提供已保存方案、本人试穿及公开图片隐私提示', async () => {
  mocks.update.mockResolvedValue({ customer: { name: '姓名', nickname: '昵称' } })
  const wrapper = mount(Me, { global: { stubs: {
    'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
    'wd-input': true,
    'wd-cell': { props: ['title', 'value'], template: '<div @click="$emit(\'click\')">{{ title }} {{ value }}</div>' },
  } } })
  show()
  await flushPromises()
  expect(wrapper.text()).toContain('123')
  expect(wrapper.text()).toContain('持有图片直链的人无需登录即可访问')
  await wrapper.findAll('button').find(button => button.text() === '保存资料')!.trigger('click')
  await flushPromises()
  expect(mocks.update).toHaveBeenCalledWith({ name: '姓名', nickname: '昵称', gender: null })
  await wrapper.findAll('div').find(element => element.text().includes('我的搭配与收藏'))!.trigger('click')
  expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/saved-list' })
  await wrapper.findAll('div').find(element => element.text().includes('本人试穿与历史'))!.trigger('click')
  expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/try-on/index' })
  wrapper.unmount()
})
