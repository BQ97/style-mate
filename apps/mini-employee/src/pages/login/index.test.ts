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

describe('登录页访客入口', () => {
  it('允许从登录页返回首页而不登录', async () => {
    const wrapper = mount(Page)
    await wrapper.find('.guest-button').trigger('click')

    expect(uni.switchTab).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/index/index' }))
    expect(mocks.loginWithWechatPhone).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('返回首页失败时提示用户', async () => {
    const wrapper = mount(Page)
    await wrapper.find('.guest-button').trigger('click')
    const options = vi.mocked(uni.switchTab).mock.calls[0][0]
    options.fail?.({ errMsg: 'switchTab:fail' })

    expect(uni.showToast).toHaveBeenCalledWith({ title: '返回首页失败，请重试', icon: 'none' })
    wrapper.unmount()
  })

  it('登录进行中不能返回访客首页', async () => {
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
})
