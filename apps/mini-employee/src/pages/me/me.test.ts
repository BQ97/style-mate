import { mount } from '@vue/test-utils'
import { computed, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './me.vue'

const mocks = vi.hoisted(() => ({
  loggedIn: null as { value: boolean } | null,
}))

vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: null, clearBranch: vi.fn() }),
  useTokenStore: () => ({ updateNowTime: () => ({ hasLogin: mocks.loggedIn?.value }) }),
  useUserStore: () => ({ userInfo: {} }),
}))
vi.mock('@/api/membership', () => ({
  getEmployeeProfile: vi.fn(),
  updateEmployeeProfile: vi.fn(),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('definePage', () => {})
vi.stubGlobal('onShow', () => {})

function openPage() {
  return mount(Page, {
    global: {
      stubs: {
        'wd-cell': {
          props: ['title'],
          template: '<button @click="$emit(\'click\')">{{ title }}</button>',
        },
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        'wd-input': true,
      },
    },
  })
}

beforeEach(() => {
  mocks.loggedIn = ref(false)
})

describe('个人页成员状态入口', () => {
  it('访客不显示空菜单，登录后显示个人菜单', async () => {
    const wrapper = openPage()
    expect(wrapper.find('.menu-list').exists()).toBe(false)
    mocks.loggedIn!.value = true
    await wrapper.vm.$nextTick()
    expect(wrapper.find('.menu-list').exists()).toBe(true)
    expect(wrapper.text()).toContain('已保存方案')
    expect(wrapper.text()).toContain('门店订阅')
    wrapper.unmount()
  })

  it.each([
    { selector: '.profile', title: '头像区域' },
    { selector: '.account-card > button', title: '成员状态' },
  ])('未登录时点击$title直接进入登录页', async ({ selector }) => {
    const wrapper = openPage()
    await wrapper.find(selector).trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/login/index' }))
    wrapper.unmount()
  })

  it.each([
    { selector: '.profile', title: '头像区域' },
    { selector: '.account-card > button', title: '成员状态' },
  ])('已登录时点击$title进入成员状态页', async ({ selector }) => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    await wrapper.find(selector).trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/membership/index' }))
    wrapper.unmount()
  })

  it('点击时登录已失效则进入登录页', async () => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    mocks.loggedIn!.value = false
    await wrapper.find('.profile').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/login/index' }))
    wrapper.unmount()
  })

  it('已登录员工可打开当前门店订阅页', async () => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    const item = wrapper.findAll('.menu-list button').find(button => button.text() === '门店订阅')
    await item?.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/subscription/index' })
    wrapper.unmount()
  })

  it('跳转失败时提示用户', async () => {
    const wrapper = openPage()
    await wrapper.find('.profile').trigger('click')
    const options = vi.mocked(uni.navigateTo).mock.calls[0][0]
    options.fail?.({ errMsg: 'navigateTo:fail' })
    expect(uni.showToast).toHaveBeenCalledWith({ title: '页面打开失败，请重试', icon: 'none' })
    wrapper.unmount()
  })
})
