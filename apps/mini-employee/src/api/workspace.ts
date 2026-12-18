import type { EmployeeRole } from './types/membership'
import type { SubscriptionCurrent } from './subscription'
import { httpGet } from '@/http/http'

export interface EmployeeWorkspaceStore {
  id: number
  name: string
  status: string
}

export interface EmployeeWorkspaceMembership {
  id: number
  store_id: number
  name: string
  status: 'active'
  role: EmployeeRole
}

export interface EmployeeWorkspace {
  store: EmployeeWorkspaceStore | null
  membership: EmployeeWorkspaceMembership | null
  service_count: number
  subscription: SubscriptionCurrent | null
}

/** 查询当前员工的有效门店上下文；无有效成员关系时服务端返回空上下文。 */
export function getEmployeeWorkspace() {
  return httpGet<EmployeeWorkspace>('/employee/store/workspace')
}
