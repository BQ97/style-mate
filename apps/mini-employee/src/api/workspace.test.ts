import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getEmployeeWorkspace } from './workspace'

const httpGet = vi.hoisted(() => vi.fn())
vi.mock('@/http/http', () => ({ httpGet }))

beforeEach(() => vi.clearAllMocks())

describe('employee workspace API', () => {
  it('requests the current store workspace endpoint', () => {
    getEmployeeWorkspace()
    expect(httpGet).toHaveBeenCalledWith('/employee/store/workspace')
  })
})
