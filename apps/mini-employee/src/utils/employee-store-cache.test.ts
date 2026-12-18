import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearEmployeeStoreCaches } from './employee-store-cache'

const storageKeys = [
  'outfit:v2:selected-garments:7:10',
  'outfit:v2:mannequin-task:7:10:42',
  'outfit:v2:try-on-task:7:11',
  'outfit:v2:selected-garments:8:10',
  'outfit:selected-garments:7:10',
]

beforeEach(() => {
  vi.mocked(uni.removeStorageSync).mockClear()
  Object.assign(uni, {
    getStorageInfoSync: vi.fn().mockReturnValue({ keys: storageKeys }),
  })
  vi.mocked(uni.getStorageSync).mockReset()
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

describe('clearEmployeeStoreCaches', () => {
  it('removes only current employee and store scoped outfit records', () => {
    clearEmployeeStoreCaches({ employeeId: 7, storeId: 10 })

    expect(uni.removeStorageSync).toHaveBeenCalledTimes(2)
    expect(uni.removeStorageSync).toHaveBeenCalledWith('outfit:v2:selected-garments:7:10')
    expect(uni.removeStorageSync).toHaveBeenCalledWith('outfit:v2:mannequin-task:7:10:42')
  })

  it('removes the wardrobe recognition recovery record only for the matching scope', () => {
    vi.mocked(uni.getStorageSync).mockReturnValue({ employeeId: 7, branchId: '10', taskId: 93 })

    clearEmployeeStoreCaches({ employeeId: 7, storeId: 10 })

    expect(uni.removeStorageSync).toHaveBeenCalledWith('employeeWardrobeRecognitionTask')
  })

  it('preserves records from another employee or store and ignores invalid scopes', () => {
    vi.mocked(uni.getStorageSync).mockReturnValue({ employeeId: 7, branchId: '11', taskId: 93 })

    clearEmployeeStoreCaches({ employeeId: 7, storeId: 10 })
    clearEmployeeStoreCaches({ employeeId: 0, storeId: 10 })
    clearEmployeeStoreCaches(null)

    expect(uni.removeStorageSync).toHaveBeenCalledTimes(2)
    expect(uni.removeStorageSync).not.toHaveBeenCalledWith('outfit:v2:try-on-task:7:11')
    expect(uni.removeStorageSync).not.toHaveBeenCalledWith('outfit:v2:selected-garments:8:10')
    expect(uni.removeStorageSync).not.toHaveBeenCalledWith('employeeWardrobeRecognitionTask')
  })
})
