import { mount } from '@vue/test-utils'
import { computed, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getEmployeeProfile, updateEmployeeProfile } from '@/api/membership'
import Page from './me.vue'

const mocks = vi.hoisted(() => ({
  loggedIn: null as { value: boolean } | null,
  onShow: null as (() => void) | null,
  branch: null as { currentBranch: { id: string, name: string, role: 'employee' | 'store_manager' } | null, clearBranch: ReturnType<typeof vi.fn> } | null,
  tokenStore: null as { updateNowTime: () => { hasLogin: boolean }, refreshEmployeeContext: ReturnType<typeof vi.fn>, logout: ReturnType<typeof vi.fn> } | null,
  userStore: null as { userInfo: Record<string, unknown>, setUserInfo: ReturnType<typeof vi.fn> } | null,
}))

vi.mock('@/store', () => ({
  useBranchStore: () => mocks.branch,
  useTokenStore: () => mocks.tokenStore,
  useUserStore: () => mocks.userStore,
}))
vi.mock('@/api/membership', () => ({
  getEmployeeProfile: vi.fn(),
  updateEmployeeProfile: vi.fn(),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('definePage', () => {})
vi.stubGlobal('onShow', (handler: () => void) => {
  mocks.onShow = handler
})

function openPage() {
  return mount(Page, {
    global: {
      stubs: {
        'wd-cell': {
          props: ['title'],
          template: '<button @click="$emit(\'click\')">{{ title }}</button>',
        },
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        'wd-input': {
          props: ['label', 'modelValue'],
          template: '<label>{{ label }}<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)"></label>',
        },
      },
    },
  })
}

beforeEach(() => {
  mocks.loggedIn = ref(false)
  mocks.onShow = null
  mocks.branch = { currentBranch: null, clearBranch: vi.fn() }
  mocks.tokenStore = {
    updateNowTime: () => ({ hasLogin: mocks.loggedIn?.value ?? false }),
    refreshEmployeeContext: vi.fn().mockResolvedValue({
      membership: { role: 'employee' },
      application: null,
    }),
    logout: vi.fn().mockResolvedValue(undefined),
  }
  mocks.userStore = { userInfo: {}, setUserInfo: vi.fn() }
  vi.mocked(getEmployeeProfile).mockReset()
  vi.mocked(updateEmployeeProfile).mockReset()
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

  it('已登录员工可从个人页打开使用说明与隐私说明', async () => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    const privacyEntry = wrapper.findAll('.menu-list button').find(button => button.text() === '隐私说明')

    await privacyEntry?.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/help/index' })
    wrapper.unmount()
  })

  it('展示服务端员工姓名、昵称、手机号和当前门店角色', async () => {
    mocks.loggedIn!.value = true
    mocks.tokenStore!.refreshEmployeeContext.mockImplementation(async () => {
      mocks.branch!.currentBranch = { id: '10', name: '湖滨店', role: 'store_manager' }
      return { membership: { role: 'store_manager' }, application: null }
    })
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 7, name: '林晓', nickname: '小林', mobile: '13800000000' },
      store: { id: 10, name: '湖滨店' },
    })

    const wrapper = openPage()
    await mocks.onShow?.()
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('小林')
    expect(wrapper.text()).toContain('湖滨店 · 店长')
    expect(wrapper.text()).toContain('手机号：13800000000')
    wrapper.unmount()
  })

  it('只提交姓名和昵称的变化并同步个人页用户身份', async () => {
    mocks.loggedIn!.value = true
    vi.mocked(getEmployeeProfile).mockResolvedValue({
      employee: { id: 7, name: '林晓', nickname: '小林', mobile: null },
      store: { id: 10, name: '湖滨店' },
    })
    vi.mocked(updateEmployeeProfile).mockResolvedValue({
      employee: { id: 7, name: '林晓', nickname: '晓晓' },
    })

    const wrapper = openPage()
    await mocks.onShow?.()
    await wrapper.vm.$nextTick()
    await wrapper.get('[aria-label="昵称"]').setValue('晓晓')
    await wrapper.find('.save-profile-button').trigger('click')

    expect(updateEmployeeProfile).toHaveBeenCalledWith({ nickname: '晓晓' })
    expect(mocks.userStore!.setUserInfo).toHaveBeenCalledWith(expect.objectContaining({ nickname: '晓晓' }))
    expect(uni.showToast).toHaveBeenCalledWith({ title: '资料已更新', icon: 'success' })
    wrapper.unmount()
  })

  it('服务端确认退出后清会话并返回登录页', async () => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    const logout = wrapper.find('.logout button')
    await logout.trigger('click')

    expect(mocks.tokenStore!.logout).toHaveBeenCalledOnce()
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/login/index' })
    wrapper.unmount()
  })

  it('退出接口失败且会话仍有效时留在页面并提示重试', async () => {
    mocks.loggedIn!.value = true
    mocks.tokenStore!.logout.mockRejectedValue(new Error('network'))
    const wrapper = openPage()

    await wrapper.find('.logout button').trigger('click')

    expect(uni.reLaunch).not.toHaveBeenCalledWith({ url: '/pages/login/index' })
    expect(uni.showToast).toHaveBeenCalledWith({ title: '退出失败，请检查网络后重试', icon: 'none' })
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
