import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useBranchStore } from '@/store/branch'
import { httpGet } from './http'

beforeEach(() => {
  vi.mocked(uni.request).mockReset()
})

describe('员工接口权限失效处理', () => {
  it('员工业务接口返回 403 时清除门店并转到成员状态页', async () => {
    useBranchStore().setCurrentBranch({ id: '10', name: '本店' })
    vi.mocked(uni.request).mockImplementation((options: any) => {
      options.success({ statusCode: 403, data: { ret: 403, msg: '无权访问' } })
      return {} as any
    })

    await expect(httpGet('/employee/wardrobe/items')).rejects.toMatchObject({ statusCode: 403 })

    expect(useBranchStore().currentBranch).toBeNull()
    expect(uni.reLaunch).toHaveBeenCalledWith({ url: '/pages/membership/index' })
  })

  it('手机号登录接口返回停用状态时交由登录页显示错误', async () => {
    useBranchStore().setCurrentBranch({ id: '10', name: '本店' })
    vi.mocked(uni.request).mockImplementation((options: any) => {
      options.success({ statusCode: 403, data: { ret: 403, msg: '员工账号已停用' } })
      return {} as any
    })

    await expect(httpGet('/employee/auth/wechat/phone-login')).rejects.toMatchObject({ statusCode: 403 })

    expect(useBranchStore().currentBranch?.id).toBe('10')
    expect(uni.reLaunch).not.toHaveBeenCalled()
  })
})
