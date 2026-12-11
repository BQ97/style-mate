import type { CustomRequestOptions } from '@/http/types'
import type {
  EmployeeInvitation,
  EmployeeJoinRequest,
  EmployeeMember,
  EmployeeMembershipCurrent,
  EmployeeMembershipResult,
  EmployeeProfileResponse,
  EmployeeProfileUpdateResponse,
  PaginatedResponse,
} from './types/membership'
import { http } from '@/http/http'

export function getEmployeeMembership() {
  return http.get<EmployeeMembershipCurrent>('/employee/membership')
}

export function applyForMembership(data: { store_id: number, name: string }) {
  return http.post<EmployeeMembershipResult>('/employee/membership/applications', data)
}

export function acceptStoreInvitation(token: string) {
  return http.post<EmployeeMembershipResult>('/employee/invitations/accept', { token })
}

export function leaveCurrentStore() {
  return http.delete<EmployeeMembershipResult>('/employee/membership')
}

export function getEmployeeProfile() {
  return http.get<EmployeeProfileResponse>('/employee/system/profile')
}

export function updateEmployeeProfile(data: { name?: string | null, nickname?: string | null }) {
  // The shared uni.request type omits PATCH, while this backend route is explicitly PATCH.
  return http<EmployeeProfileUpdateResponse>({
    url: '/employee/system/profile',
    method: 'PATCH',
    data,
  } as unknown as CustomRequestOptions)
}

export function getStoreMembers(params: { current_page: number, per_page: number }) {
  return http.get<PaginatedResponse<EmployeeMember>>('/employee/store/members', params)
}

export function getStoreJoinRequests(params: { current_page: number, per_page: number }) {
  return http.get<PaginatedResponse<EmployeeJoinRequest>>('/employee/store/join-requests', params)
}

export function approveJoinRequest(membershipId: number) {
  return http.post<EmployeeMembershipResult>(`/employee/store/join-requests/${membershipId}/approve`)
}

export function rejectJoinRequest(membershipId: number) {
  return http.post<EmployeeMembershipResult>(`/employee/store/join-requests/${membershipId}/reject`)
}

export function createStoreInvitation(expiresAt: string) {
  return http.post<EmployeeInvitation>('/employee/store/invitations', { expires_at: expiresAt })
}

export function removeStoreMember(employeeId: number) {
  return http.delete<{ employee_id: number, status: 'removed' }>(`/employee/store/members/${employeeId}`)
}
