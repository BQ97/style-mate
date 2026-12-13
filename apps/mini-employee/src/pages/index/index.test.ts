import { mount } from '@vue/test-utils'
import { computed, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loggedIn: null as { value: boolean } | null,
}))

vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: null }),
  useTokenStore: () => ({
    get validToken() { return mocks.loggedIn?.value ? 'token' : '' },
    updateNowTime: () => ({ hasLogin: mocks.loggedIn?.value }),
  }),
  useUserStore: () => ({ userInfo: { nickname: '员工' } }),
}))
vi.mock('@/api/images', () => ({ fetchPrivateImage: vi.fn() }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeItems: vi.fn() }))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onShow', 'onHide', 'onPullDownRefresh'])
  vi.stubGlobal(name, () => {})

function openPage() {
  return mount(Page, {
    global: {
      stubs: {
        'wd-cell-group': { template: '<div><slot /></div>' },
        'wd-cell': {
          props: ['title'],
          template: '<button @click="$emit(\'click\')">{{ title }}<slot name="prefix" /><slot name="suffix" /></button>',
        },
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
      },
    },
  })
}

beforeEach(() => {
  mocks.loggedIn = ref(false)
})

describe('首页快捷入口', () => {
  const actions = [
    { title: 'AI 搭配', path: '/pages/outfit/editor' },
    { title: '虚拟试穿', path: '/pages/try-on/index' },
    { title: '添加衣物', path: '/pages/wardrobe/add' },
  ]

  it('访客只看到三个快捷入口，登录状态变化后显示或隐藏已保存方案', async () => {
    const wrapper = openPage()
    expect(wrapper.findAll('.action-row')).toHaveLength(3)
    expect(wrapper.text()).not.toContain('已保存方案')
    mocks.loggedIn!.value = true
    await wrapper.vm.$nextTick()
    expect(wrapper.findAll('.action-row')).toHaveLength(5)
    expect(wrapper.text()).toContain('已保存方案')
    expect(wrapper.text()).toContain('门店订阅')
    mocks.loggedIn!.value = false
    await wrapper.vm.$nextTick()
    expect(wrapper.text()).not.toContain('已保存方案')
    expect(wrapper.text()).not.toContain('门店订阅')
    wrapper.unmount()
  })

  it.each(actions)('访客点击$title直接重启到登录页', async ({ title }) => {
    const wrapper = openPage()
    const action = wrapper.findAll('.action-row').find(item => item.text().includes(title))
    expect(action).toBeDefined()
    await action!.trigger('click')
    expect(uni.reLaunch).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/login/index' }))
    expect(uni.navigateTo).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it.each([...actions, { title: '已保存方案', path: '/pages/outfit/index' }, { title: '门店订阅', path: '/pages/subscription/index' }])('登录后点击$title进入对应页面', async ({ title, path }) => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    const action = wrapper.findAll('.action-row').find(item => item.text().includes(title))
    expect(action).toBeDefined()
    await action!.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: path })
    expect(uni.reLaunch).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('点击时登录状态已失效则直接进入登录页', async () => {
    mocks.loggedIn!.value = true
    const wrapper = openPage()
    mocks.loggedIn!.value = false
    await wrapper.find('.action-row').trigger('click')
    expect(uni.reLaunch).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/login/index' }))
    expect(uni.navigateTo).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('登录页跳转失败时提示用户', async () => {
    const wrapper = openPage()
    await wrapper.find('.action-row').trigger('click')
    const options = vi.mocked(uni.reLaunch).mock.calls[0][0]
    options.fail?.({ errMsg: 'reLaunch:fail' })
    expect(uni.showToast).toHaveBeenCalledWith({ title: '打开登录页失败，请重试', icon: 'none' })
    wrapper.unmount()
  })
})
