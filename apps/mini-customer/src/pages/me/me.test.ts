import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, expect, it, vi } from 'vitest'
import { computed, reactive, ref } from 'vue'
import Me from './me.vue'

const mocks = vi.hoisted(() => ({
  token: { hasLogin: false, validToken: '', ensureValidSession: (): boolean => false, logout: vi.fn() },
  user: { userInfo: null as null | { id: number, name: string, nickname: string, mobile: string }, fetchUserInfo: vi.fn() },
  navigateTo: vi.fn(),
  switchTab: vi.fn(),
}))
vi.mock('@/store', () => ({ useTokenStore: () => mocks.token, useUserStore: () => mocks.user }))
let show: () => void

beforeEach(() => {
  vi.clearAllMocks()
  mocks.token = reactive({ hasLogin: true, validToken: 'one', ensureValidSession: () => true, logout: vi.fn() })
  mocks.user = reactive({
    userInfo: { id: 1, name: '姓名', nickname: '昵称', mobile: '13800000000' },
    fetchUserInfo: vi.fn().mockResolvedValue({ id: 1, name: '姓名', nickname: '昵称', mobile: '13800000000' }),
  })
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('uni', { navigateTo: mocks.navigateTo, switchTab: mocks.switchTab })
})

it('shows a concise overview and opens each relevant destination', async () => {
  const wrapper = mount(Me, {
    global: {
      stubs: {
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        'wd-cell': { props: ['title'], template: '<div @click="$emit(\'click\')">{{ title }}</div>' },
      },
    },
  })
  show()
  await flushPromises()
  expect(wrapper.text()).toContain('昵称')
  expect(wrapper.text()).toContain('138****0000')
  expect(wrapper.find('wd-input').exists()).toBe(false)
  expect(wrapper.text()).not.toContain('图片保存在公开存储')

  await wrapper.findAll('div').find(element => element.text().includes('我的衣橱'))!.trigger('click')
  expect(mocks.switchTab).toHaveBeenCalledWith({ url: '/pages/wardrobe/index' })
  await wrapper.findAll('div').find(element => element.text().includes('我的搭配'))!.trigger('click')
  expect(mocks.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/saved-list' })
  await wrapper.findAll('div').find(element => element.text().includes('穿搭偏好'))!.trigger('click')
  expect(mocks.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/preferences' })
  const feedbackButton = wrapper.find('button[open-type="feedback"]')
  expect(feedbackButton.exists()).toBe(true)
  expect(feedbackButton.text()).toContain('意见反馈')
  expect(wrapper.text().indexOf('意见反馈')).toBeGreaterThan(wrapper.text().indexOf('穿搭偏好'))
  expect(wrapper.text().indexOf('意见反馈')).toBeLessThan(wrapper.text().indexOf('当前版本'))
  expect(wrapper.text()).toContain('当前版本')
  expect(wrapper.text()).not.toContain('试穿记录')
  await wrapper.find('.mb-4.flex')!.trigger('click')
  expect(mocks.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/me/profile' })
})

it('offers login instead of account controls when signed out', () => {
  mocks.token = reactive({ hasLogin: false, validToken: '', ensureValidSession: () => false, logout: vi.fn() })
  const wrapper = mount(Me, {
    global: {
      stubs: {
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        'wd-cell': true,
      },
    },
  })
  expect(wrapper.text()).toContain('登录后管理你的穿搭')
  expect(wrapper.text()).not.toContain('退出登录')
})
