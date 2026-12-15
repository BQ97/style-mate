import { httpGet, httpPatch, httpPost } from '@/http/http'

export interface CustomerProfile {
  id: number
  name: string | null
  nickname: string | null
  mobile: string | null
  gender: 'male' | 'female' | null
}

export interface CustomerAuthProfile {
  id: number
  name: string | null
}

export interface WechatPhoneLoginParams {
  login_code: string
  phone_code: string
}

export interface CustomerLoginResponse {
  access_token: string
  token_type: 'Bearer'
  mobile_update_required: boolean
  customer: CustomerAuthProfile
}

export interface CustomerProfileResponse {
  customer: CustomerProfile
}

export interface CustomerProfileUpdate {
  name?: string | null
  nickname?: string | null
  gender?: 'male' | 'female' | null
}

export interface CustomerProfileUpdateResponse {
  customer: Pick<CustomerProfile, 'id' | 'name' | 'nickname' | 'gender'>
}

export interface CustomerLogoutResponse {
  revoked: boolean
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

function isPositiveInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

function isNullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string'
}

function isCustomerGender(value: unknown): value is 'male' | 'female' | null {
  return value === null || value === 'male' || value === 'female'
}

function invalidResponse(endpoint: string): never {
  throw new Error(`顾客接口响应格式无效：${endpoint}`)
}

function parseCustomerLoginResponse(value: unknown): CustomerLoginResponse {
  if (!isRecord(value)) {
    return invalidResponse('微信手机号登录')
  }
  const token = value.access_token
  const tokenType = value.token_type
  const mobileUpdateRequired = value.mobile_update_required
  const customer = value.customer
  if (
    typeof token !== 'string'
    || token.trim().length === 0
    || token !== token.trim()
    || tokenType !== 'Bearer'
    || typeof mobileUpdateRequired !== 'boolean'
    || !isRecord(customer)
    || !isPositiveInteger(customer.id)
    || !isNullableString(customer.name)
  ) {
    return invalidResponse('微信手机号登录')
  }

  return {
    access_token: token,
    token_type: 'Bearer',
    mobile_update_required: mobileUpdateRequired,
    customer: {
      id: customer.id,
      name: customer.name,
    },
  }
}

function parseCustomerProfileResponse(value: unknown): CustomerProfileResponse {
  if (!isRecord(value) || !isRecord(value.customer)) {
    return invalidResponse('个人资料查询')
  }
  const customer = value.customer
  const id = customer.id
  const name = customer.name
  const nickname = customer.nickname
  const mobile = customer.mobile
  const gender = customer.gender
  if (
    !isPositiveInteger(id)
    || !isNullableString(name)
    || !isNullableString(nickname)
    || !isNullableString(mobile)
    || !isCustomerGender(gender)
  ) {
    return invalidResponse('个人资料查询')
  }

  return {
    customer: {
      id,
      name,
      nickname,
      mobile,
      gender,
    },
  }
}

function parseCustomerProfileUpdateResponse(value: unknown): CustomerProfileUpdateResponse {
  if (!isRecord(value) || !isRecord(value.customer)) {
    return invalidResponse('个人资料更新')
  }
  const customer = value.customer
  const id = customer.id
  const name = customer.name
  const nickname = customer.nickname
  const gender = customer.gender
  if (!isPositiveInteger(id) || !isNullableString(name) || !isNullableString(nickname) || !isCustomerGender(gender)) {
    return invalidResponse('个人资料更新')
  }

  return {
    customer: {
      id,
      name,
      nickname,
      gender,
    },
  }
}

function parseCustomerLogoutResponse(value: unknown): CustomerLogoutResponse {
  if (!isRecord(value) || typeof value.revoked !== 'boolean') {
    return invalidResponse('退出登录')
  }
  return { revoked: value.revoked }
}

export async function loginWithWechatPhone(params: WechatPhoneLoginParams) {
  const response = await httpPost<unknown>('/api/customer/auth/wechat/phone-login', params)
  return parseCustomerLoginResponse(response)
}

export async function getCustomerProfile() {
  const response = await httpGet<unknown>('/api/customer/system/profile')
  return parseCustomerProfileResponse(response)
}

export async function updateCustomerProfile(data: CustomerProfileUpdate) {
  const response = await httpPatch<unknown>('/api/customer/system/profile', data)
  return parseCustomerProfileUpdateResponse(response)
}

export async function logoutCustomer() {
  const response = await httpPost<unknown>('/api/customer/auth/logout')
  return parseCustomerLogoutResponse(response)
}
