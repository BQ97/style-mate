import { adminRequest, fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export interface AdminEmployee {
	id: number;
	name: string | null;
	nickname: string | null;
	mobile: string;
	last_login_at: string | null;
	role: 'store_manager' | 'employee';
	status: 'active' | 'disabled';
	store: { id: number; name: string } | null;
}

export interface AdminEmployeeDetail {
	id: number;
	name: string | null;
	nickname: string | null;
	role: 'store_manager' | 'employee';
	status: 'active' | 'disabled';
}

export interface AdminEmployeeMembership {
	id: number;
	store_id: number;
	name: string;
	status: 'active' | 'pending' | 'removed' | 'rejected';
	store: { id: number; name: string } | null;
}

export interface CreateEmployeeInput {
	mobile: string;
	name?: string | null;
	nickname?: string | null;
}

export interface UpdateEmployeeInput {
	name?: string | null;
	nickname?: string | null;
	role?: 'store_manager' | 'employee';
}

export function getEmployeePage(
	params: Record<string, unknown>
): Promise<AdminPage<AdminEmployee>> {
	return fetchAdminPage<AdminEmployee>('employees', params);
}

export function getEmployee(
	id: number
): Promise<{ employee: AdminEmployeeDetail; stores: AdminEmployeeMembership[] }> {
	return adminRequest({ url: `employees/${id}`, method: 'GET' });
}

export function createEmployee(data: CreateEmployeeInput): Promise<{ employee: AdminEmployeeDetail }> {
	return adminRequest({ url: 'employees', method: 'POST', data });
}

export function updateEmployee(
	id: number,
	data: UpdateEmployeeInput
): Promise<{ employee: AdminEmployeeDetail }> {
	return adminRequest({ url: `employees/${id}`, method: 'PATCH', data });
}

export function updateEmployeeMembership(
	id: number,
	data: { store_id: number | null; name: string }
): Promise<{ membership: AdminEmployeeMembership | null }> {
	return adminRequest({ url: `employees/${id}/membership`, method: 'PUT', data });
}

export function updateEmployeeStatus(
	id: number,
	status: 'active' | 'disabled'
): Promise<{ employee_id: number; status: 'active' | 'disabled' }> {
	return adminRequest({
		url: `employees/${id}/status`,
		method: 'PATCH',
		data: { status },
	});
}
