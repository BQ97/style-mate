import { getCustomerProfile } from '@/api/customer'
import { describe, expect, it, vi } from 'vitest'
import { useUserStore } from './user'

vi.mock('@/api/customer', () => ({
  getCustomerProfile: vi.fn(),
}))

const customer = {
  id: 42,
  name: 'Taylor',
  nickname: 'T',
  mobile: '13800000000',
  gender: null,
}

function deferred<T>() {
  let resolve: (value: T) => void = () => {}
  const promise = new Promise<T>((resolvePromise) => {
    resolve = resolvePromise
  })
  return { promise, resolve }
}

describe('useUserStore', () => {
  it('初始状态不包含任何顾客资料', () => {
    expect(useUserStore().userInfo).toBeNull()
  })

  it('setUserInfo 保存服务端顾客资料', () => {
    const store = useUserStore()
    store.setUserInfo(customer)

    expect(store.userInfo).toEqual(customer)
  })

  it('clearUserInfo 清空当前账号资料和持久化缓存', () => {
    const store = useUserStore()
    store.setUserInfo(customer)

    store.clearUserInfo()

    expect(store.userInfo).toBeNull()
    expect(uni.removeStorageSync).toHaveBeenCalledWith('user')
  })

  it('fetchUserInfo 从顾客资料接口更新状态', async () => {
    const store = useUserStore()
    vi.mocked(getCustomerProfile).mockResolvedValue({ customer })

    await store.fetchUserInfo()

    expect(getCustomerProfile).toHaveBeenCalledOnce()
    expect(store.userInfo).toEqual(customer)
  })

  it('清除身份后忽略迟到的 profile 响应', async () => {
    const store = useUserStore()
    const pending = deferred<{ customer: typeof customer }>()
    vi.mocked(getCustomerProfile).mockReturnValue(pending.promise)

    const request = store.fetchUserInfo()
    store.clearUserInfo()
    pending.resolve({ customer })

    await expect(request).resolves.toBeNull()
    expect(store.userInfo).toBeNull()
  })

  it('资料更新只允许写回同一份身份版本', () => {
    const store = useUserStore()
    const originalRevision = store.getProfileRevision()

    expect(store.setUserInfoIfCurrent(customer, originalRevision)).toBe(true)
    const staleRevision = store.getProfileRevision()
    store.clearUserInfo()

    expect(store.setUserInfoIfCurrent(customer, staleRevision)).toBe(false)
    expect(store.userInfo).toBeNull()
  })
})
