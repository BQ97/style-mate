import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loginWithWechatPhone: vi.fn(),
}))

vi.mock('@/store', () => ({
  useTokenStore: () => ({ loginWithWechatPhone: mocks.loginWithWechatPhone }),
  useBranchStore: () => ({ currentBranch: null }),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('definePage', () => {})

beforeEach(() => {
  mocks.loginWithWechatPhone.mockReset()
})

describe('员工登录页', () => {
  it('不提供跳过登录进入业务页面的入口', () => {
    const wrapper = mount(Page)

    expect(wrapper.find('.guest-button').exists()).toBe(false)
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
