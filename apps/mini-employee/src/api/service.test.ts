import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createServiceClaimLink, getServiceDetail, revokeServiceClaimLink } from './service'

const http = vi.hoisted(() => ({ httpDelete: vi.fn(), httpGet: vi.fn(), httpPost: vi.fn() }))
vi.mock('@/http/http', () => http)

beforeEach(() => vi.clearAllMocks())

describe('employee service API', () => {
  it('uses employee scoped routes for service details and claim links', () => {
    getServiceDetail(12)
    createServiceClaimLink(12, '2026-12-20T12:00:00Z')
    revokeServiceClaimLink(12, 34)

    expect(http.httpGet).toHaveBeenCalledWith('/employee/services/12')
    expect(http.httpPost).toHaveBeenCalledWith('/employee/services/12/claim-links', { expires_at: '2026-12-20T12:00:00Z' })
    expect(http.httpDelete).toHaveBeenCalledWith('/employee/services/12/claim-links/34')
  })
})
