import { httpGet, httpPatch, httpPost } from '@/http/http'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  getCustomerProfile,
  loginWithWechatPhone,
  logoutCustomer,
  updateCustomerPhone,
  updateCustomerProfile,
} from './customer'

vi.mock('@/http/http', () => ({
  httpGet: vi.fn(),
  httpPatch: vi.fn(),
  httpPost: vi.fn(),
}))

const validLoginResponse = {
  access_token: 'sanctum-token',
  token_type: 'Bearer',
  mobile_update_required: false,
  customer: { id: 8, name: null },
}

const validProfileResponse = {
  customer: { id: 8, name: 'Taylor', nickname: 'T', mobile: '13800000000', gender: null },
}

describe('customer API contract and response validation', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('uses the WeChat phone login endpoint and one-time code field names', async () => {
    vi.mocked(httpPost).mockResolvedValue(validLoginResponse)
    const params = { login_code: 'wx-login-code', phone_code: 'wx-phone-code' }

    await expect(loginWithWechatPhone(params)).resolves.toEqual(validLoginResponse)

    expect(httpPost).toHaveBeenCalledWith('/customer/auth/wechat/phone-login', params)
  })

  it.each([
    ['missing', { ...validLoginResponse, access_token: undefined }],
    ['blank', { ...validLoginResponse, access_token: '   ' }],
    ['surrounded by whitespace', { ...validLoginResponse, access_token: ' token ' }],
    ['array', { ...validLoginResponse, access_token: ['bad-token'] }],
    ['object', { ...validLoginResponse, access_token: { token: 'bad-token' } }],
    ['wrong token type', { ...validLoginResponse, token_type: 'Basic' }],
    ['missing customer', { ...validLoginResponse, customer: undefined }],
  ])('rejects malformed login response (%s) before returning a token', async (_label, response) => {
    vi.mocked(httpPost).mockResolvedValue(response)

    await expect(loginWithWechatPhone({ login_code: 'login', phone_code: 'phone' }))
      .rejects
      .toThrow('顾客接口响应格式无效：微信手机号登录')
  })

  it('validates the profile envelope and its required nullable fields', async () => {
    vi.mocked(httpGet).mockResolvedValue(validProfileResponse)
    await expect(getCustomerProfile()).resolves.toEqual(validProfileResponse)
    expect(httpGet).toHaveBeenCalledWith('/customer/system/profile')

    vi.mocked(httpGet).mockResolvedValue({ customer: { id: 8, name: 'Taylor' } })
    await expect(getCustomerProfile())
      .rejects
      .toThrow('顾客接口响应格式无效：个人资料查询')
  })

  it('validates profile updates and logout responses', async () => {
    const updatedProfile = { customer: { id: 8, name: 'Taylor', nickname: null, gender: null } }
    vi.mocked(httpPatch).mockResolvedValue(updatedProfile)
    await expect(updateCustomerProfile({ name: 'Taylor' })).resolves.toEqual(updatedProfile)
    expect(httpPatch).toHaveBeenCalledWith('/customer/system/profile', { name: 'Taylor' })

    vi.mocked(httpPatch).mockResolvedValue({ customer: { id: '8', name: 'Taylor', nickname: null } })
    await expect(updateCustomerProfile({ name: 'Taylor' }))
      .rejects
      .toThrow('顾客接口响应格式无效：个人资料更新')

    vi.mocked(httpPost).mockResolvedValue({ revoked: true })
    await expect(logoutCustomer()).resolves.toEqual({ revoked: true })
    expect(httpPost).toHaveBeenCalledWith('/customer/auth/logout')

    vi.mocked(httpPost).mockResolvedValue({ revoked: 'true' })
    await expect(logoutCustomer())
      .rejects
      .toThrow('顾客接口响应格式无效：退出登录')
  })

  it('uses the phone update endpoint and validates its response', async () => {
    vi.mocked(httpPost).mockResolvedValue({
      customer: { id: 8, mobile: '138****0000' },
      changes_remaining: 2,
    })

    await expect(updateCustomerPhone('wechat-phone-code')).resolves.toEqual({
      customer: { id: 8, mobile: '138****0000' },
      changes_remaining: 2,
    })
    expect(httpPost).toHaveBeenCalledWith(
      '/customer/system/profile/phone',
      { phone_code: 'wechat-phone-code' },
      undefined,
      undefined,
      { hideErrorToast: true },
    )

    vi.mocked(httpPost).mockResolvedValue({ customer: { id: 8, mobile: null }, changes_remaining: 2 })
    await expect(updateCustomerPhone('wechat-phone-code'))
      .rejects
      .toThrow('顾客接口响应格式无效：手机号变更')
  })
})
