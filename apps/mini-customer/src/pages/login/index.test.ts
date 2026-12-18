import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loginWithPhone: vi.fn(),
}))

vi.mock('@/store/token', () => ({
  useTokenStore: () => ({ loginWithPhone: mocks.loginWithPhone }),
}))

vi.mock('@dcloudio/uni-app', () => ({
  onLoad: vi.fn(),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('definePage', () => {})

function mountPage() {
  return mount(Page)
}

beforeEach(() => {
  mocks.loginWithPhone.mockReset()
  Object.assign(uni, {
    login: vi.fn(({ success }: UniApp.LoginOptions) => success?.({
      code: 'login-code',
      errMsg: 'login:ok',
      authResult: '',
    })),
  })
})

describe('登录页访客入口', () => {
  it('在微信手机号登录按钮下方显示暂不登录', () => {
    const wrapper = mountPage()

    expect(wrapper.find('.phone-login-button').element.nextElementSibling?.classList.contains('guest-button'))
      .toBe(true)
    const guest = wrapper.find('.guest-button').element
    const version = wrapper.find('.version-tip').element
    expect(guest.compareDocumentPosition(version) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(wrapper.text()).not.toContain('登录即表示你授权使用微信手机号识别顾客账号')
    wrapper.unmount()
  })

  it('允许从登录页进入首页而不登录', async () => {
    const wrapper = mountPage()
    await wrapper.find('.guest-button').trigger('click')

    expect(uni.switchTab).toHaveBeenCalledWith(expect.objectContaining({ url: '/pages/index/index' }))
    expect(mocks.loginWithPhone).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('返回首页失败时提示用户', async () => {
    const wrapper = mountPage()
    await wrapper.find('.guest-button').trigger('click')
    const options = vi.mocked(uni.switchTab).mock.calls[0][0]
    options.fail?.({ errMsg: 'switchTab:fail' })

    expect(uni.showToast).toHaveBeenCalledWith({ title: '返回首页失败，请重试', icon: 'none' })
    wrapper.unmount()
  })

  it('登录进行中不能进入访客首页', async () => {
    mocks.loginWithPhone.mockReturnValue(new Promise(() => {}))
    const wrapper = mountPage()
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
