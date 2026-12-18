import { httpDelete, httpGet, httpPost } from '@/http/http'

export interface ClaimLink {
  id: number
  expires_at: string
  revoked_at: string | null
  created_at: string
}

export interface ServiceDetail {
  service: {
    id: number
    store_id: number
    created_by_employee_id: number
    customer_name: string | null
    customer_phone: string | null
    needs: string | null
    created_at: string
  }
  claim_links: ClaimLink[]
}

export interface ClaimLinkCreated {
  link_id: number
  token: string
  expires_at: string
  url: string
}

export interface ClaimLinkRevoked {
  link_id: number
  revoked: boolean
}

export function getServiceDetail(serviceId: number) {
  return httpGet<ServiceDetail>(`/employee/services/${serviceId}`)
}

export function createServiceClaimLink(serviceId: number, expiresAt: string) {
  return httpPost<ClaimLinkCreated>(`/employee/services/${serviceId}/claim-links`, { expires_at: expiresAt })
}

export function revokeServiceClaimLink(serviceId: number, linkId: number) {
  return httpDelete<ClaimLinkRevoked>(`/employee/services/${serviceId}/claim-links/${linkId}`)
}
