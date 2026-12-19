import { flushPromises, mount } from '@vue/test-utils'
import { computed, nextTick, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loggedIn: null as { value: boolean } | null,
  branch: null as { value: { id: string, name: string, role: 'employee' | 'store_manager' } | null } | null,
  hooks: {} as Record<string, () => void>,
  getWardrobeItems: vi.fn(),
}))

vi.mock('@/store', () => ({
  useBranchStore: () => ({ get currentBranch() { return mocks.branch?.value ?? null } }),
  useTokenStore: () => ({
    get validToken() { return mocks.loggedIn?.value ? 'token' : '' },
    updateNowTime: () => ({ hasLogin: mocks.loggedIn?.value }),
  }),
  useUserStore: () => ({ userInfo: { nickname: '员工' } }),
}))
vi.mock('@/api/wardrobe', () => ({ getWardrobeItems: mocks.getWardrobeItems }))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onShow', 'onHide', 'onPullDownRefresh']) {
  vi.stubGlobal(name, (callback: () => void) => {
    mocks.hooks[name] = callback
  })
}

function openPage() {
  return mount(Page, {
    global: {
      stubs: {
        'wd-cell-group': { template: '<div><slot /></div>' },
        'wd-cell': {
          props: ['title'],
          template: '<button @click="$emit(\'click\')"><span class="cell-title">{{ title }}</span><slot name="prefix" /><slot name="suffix" /></button>',
        },
        'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' },
        'GarmentImage': { name: 'GarmentImage', props: { path: String, previewDisabled: Boolean }, template: '<div class="garment-image-stub" />' },
      },
    },
  })
}

beforeEach(() => {
  mocks.loggedIn = ref(false)
  mocks.branch = ref(null)
  mocks.hooks = {}
  mocks.getWardrobeItems.mockReset()
})

afterEach(() => {
  mocks.hooks.onHide?.()
})

describe('首页快捷入口', () => {
  const actions = [
    { title: '添加衣物', path: '/pages/wardrobe/add' },
    { title: '智能穿搭', path: '/pages/outfit/editor' },
    { title: '虚拟试穿', path: '/pages/outfit/index' },
  ]

  it('按确认顺序展示快捷入口，访客隐藏门店订阅', async () => {
    const wrapper = openPage()
    const guestTitles = wrapper.findAll('.action-row .cell-title').map(item => item.text())
    expect(guestTitles).toEqual(['添加衣物', '智能穿搭', '虚拟试穿'])
    mocks.loggedIn!.value = true
    await wrapper.vm.$nextTick()
    const titles = wrapper.findAll('.action-row .cell-title').map(item => item.text())
    expect(titles).toEqual(['添加衣物', '智能穿搭', '虚拟试穿', '门店订阅'])
    expect(wrapper.text()).not.toContain('已保存方案')
    mocks.loggedIn!.value = false
    await wrapper.vm.$nextTick()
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

  it.each([...actions, { title: '门店订阅', path: '/pages/subscription/index' }])('登录后点击$title进入对应页面', async ({ title, path }) => {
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

  it('按客户端首页卡片排版展示真实最近衣物，并在切店后丢弃旧门店响应', async () => {
    mocks.loggedIn!.value = true
    mocks.branch!.value = { id: '2', name: '真实门店 A', role: 'employee' }
    mocks.getWardrobeItems
      .mockResolvedValueOnce({ data: [{ id: 11, image_ref: 'private/11.png', category_label: '上衣', subcategory_label: '衬衫', color_label: '白色', season_labels: ['春季', '秋季'] }] })
      .mockResolvedValueOnce({ data: [{ id: 22, image_ref: null, category_label: '裤装', subcategory_label: null, color_label: null, season_labels: [] }] })

    const wrapper = openPage()
    mocks.hooks.onShow()
    await flushPromises()
    expect(mocks.getWardrobeItems).toHaveBeenCalledWith({ current_page: 1, per_page: 2 })
    expect(wrapper.text()).toContain('真实门店 A')
    expect(wrapper.text()).toContain('上衣 · 衬衫')
    expect(wrapper.text()).toContain('白色 · 春季 / 秋季')
    const image = wrapper.findComponent({ name: 'GarmentImage' })
    expect(image.props('path')).toBe('private/11.png')
    expect(image.props('previewDisabled')).toBe(true)
    await wrapper.find('.recent-item').trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/wardrobe/detail?id=11' })

    mocks.branch!.value = { id: '3', name: '真实门店 B', role: 'store_manager' }
    await nextTick()
    await flushPromises()

    expect(mocks.getWardrobeItems).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('真实门店 B')
    expect(wrapper.text()).toContain('裤装')
    expect(wrapper.text()).toContain('未填写颜色 · 未填写季节')
    expect(wrapper.text()).not.toContain('上衣 · 衬衫')
    expect(wrapper.text()).not.toContain('今日搭配灵感')
    expect(wrapper.text()).not.toContain('假人展示图 · 视觉预览')
    wrapper.unmount()
  })

  it('将门店空衣橱和加载失败展示为不同真实状态', async () => {
    mocks.loggedIn!.value = true
    mocks.branch!.value = { id: '2', name: '真实门店', role: 'employee' }
    mocks.getWardrobeItems.mockRejectedValueOnce(new Error('network')).mockResolvedValue({ data: [] })

    const wrapper = openPage()
    mocks.hooks.onShow()
    await flushPromises()
    expect(wrapper.text()).toContain('衣物加载失败')

    await wrapper.findAll('button').find(button => button.text().includes('重试'))!.trigger('click')
    await flushPromises()
    expect(mocks.getWardrobeItems).toHaveBeenCalledTimes(3)
    expect(wrapper.text()).toContain('门店还没有衣物')
    expect(wrapper.text()).not.toContain('衣物加载失败')
    wrapper.unmount()
  })
})
