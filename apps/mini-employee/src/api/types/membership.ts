export type EmployeeRole = 'employee' | 'store_manager'
export type MembershipStatus = 'active' | 'pending' | 'removed' | 'rejected'

export interface EmployeeStoreSummary {
  id: number
  name: string
}

export interface EmployeeMembership {
  id: number
  store_id: number
  name: string
  status: 'active'
  role: EmployeeRole
  store: EmployeeStoreSummary | null
}

export interface EmployeeMembershipApplication {
  id: number
  store_id: number
  name: string
  status: 'pending'
  store: EmployeeStoreSummary | null
}

export interface EmployeeMembershipCurrent {
  membership: EmployeeMembership | null
  application: EmployeeMembershipApplication | null
}

export interface EmployeeProfile {
  id: number
  name: string | null
  nickname: string | null
  mobile: string | null
}

export interface EmployeeProfileResponse {
  employee: EmployeeProfile
  store: EmployeeStoreSummary | null
}

export interface EmployeeProfileUpdateResponse {
  employee: Pick<EmployeeProfile, 'id' | 'name' | 'nickname'>
}

export interface EmployeeMembershipResult {
  membership_id: number
  status: 'pending' | 'active' | 'rejected' | 'removed'
  store_id?: number
}

export interface EmployeeMember {
  id: number
  store_id: number
  employee_id: number
  name: string
  status: 'active' | 'removed'
  reviewed_at: string | null
  created_at: string
  employee: {
    id: number
    name: string | null
    nickname: string | null
    role: EmployeeRole
    status: string
  } | null
}

export interface EmployeeJoinRequest {
  id: number
  store_id: number
  employee_id: number
  name: string
  status: 'pending' | 'rejected'
  reviewed_at: string | null
  created_at: string
  employee: EmployeeMember['employee']
}

export interface PaginatedResponse<T> {
  current_page: number
  data: T[]
  last_page: number
  per_page: number
  total: number
}

export interface EmployeeInvitation {
  invitation_id: number
  token: string
  expires_at: string
}
