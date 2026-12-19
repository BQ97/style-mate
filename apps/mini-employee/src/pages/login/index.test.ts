import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loginWithWechatPhone: vi.fn(),
  clearSession: vi.fn(),
}))

vi.mock('@/store', () => ({
  useTokenStore: () => ({
    loginWithWechatPhone: mocks.loginWithWechatPhone,
    clearSession: mocks.clearSession,
    updateNowTime: () => ({ hasLogin: false }),
  }),
  useBranchStore: () => ({ currentBranch: null }),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('definePage', () => {})

beforeEach(() => {
  mocks.loginWithWechatPhone.mockReset()
  mocks.clearSession.mockReset()
})

describe('员工登录页', () => {
  it('允许暂不登录进入工作台且不调用登录接口', async () => {
    const wrapper = mount(Page)
    await wrapper.find('.guest-button').trigger('click')

    expect(uni.switchTab).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/index/index' }))
    expect(mocks.loginWithWechatPhone).not.toHaveBeenCalled()
    expect(mocks.clearSession).toHaveBeenCalled()
    wrapper.unmount()
  })

  it('返回工作台失败时提示用户', async () => {
    const wrapper = mount(Page)
    await wrapper.find('.guest-button').trigger('click')
    const options = vi.mocked(uni.switchTab).mock.calls[0][0]
    options.fail?.({ errMsg: 'switchTab:fail' })

    expect(uni.showToast).toHaveBeenCalledWith({ title: '返回首页失败，请重试', icon: 'none' })
    wrapper.unmount()
  })

  it('登录进行中禁用暂不登录按钮', async () => {
    mocks.loginWithWechatPhone.mockReturnValue(new Promise(() => {}))
    const wrapper = mount(Page)
    wrapper.find('[open-type="getPhoneNumber"]').element.dispatchEvent(
      new CustomEvent('getphonenumber', { detail: { code: 'phone-code' } }),
    )
    await wrapper.vm.$nextTick()

    expect(wrapper.find('.guest-button').attributes('disabled')).toBeDefined()
    await wrapper.find('.guest-button').trigger('click')
    expect(uni.switchTab).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('拒绝手机号授权时留在登录页并提示原因', async () => {
    const wrapper = mount(Page)
    wrapper.find('[open-type="getPhoneNumber"]').element.dispatchEvent(
      new CustomEvent('getphonenumber', { detail: { errMsg: 'getPhoneNumber:fail user deny' } }),
    )
    await wrapper.vm.$nextTick()

    expect(uni.showToast).toHaveBeenCalledWith({ title: '需要授权手机号才能登录', icon: 'none' })
    expect(mocks.loginWithWechatPhone).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('登录进行中禁用手机号授权按钮', async () => {
    mocks.loginWithWechatPhone.mockReturnValue(new Promise(() => {}))
    const wrapper = mount(Page)
    wrapper.find('[open-type="getPhoneNumber"]').element.dispatchEvent(
      new CustomEvent('getphonenumber', { detail: { code: 'phone-code' } }),
    )
    await wrapper.vm.$nextTick()

    expect(wrapper.find('[open-type="getPhoneNumber"]').attributes('disabled')).toBeDefined()
    wrapper.unmount()
  })
})
