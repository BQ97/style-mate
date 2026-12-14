import { adminRequest, fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export type CustomerStatus = 'active' | 'disabled';

export interface AdminCustomer {
	id: number;
	name: string | null;
	nickname: string | null;
	mobile: string;
	last_login_at: string | null;
	status: CustomerStatus;
	created_at: string;
}

export interface AdminCustomerDetail {
	customer: Omit<AdminCustomer, 'mobile' | 'last_login_at'>;
	claim_summary: { total: number };
}

export function getCustomerPage(
	params: Record<string, unknown>
): Promise<AdminPage<AdminCustomer>> {
	return fetchAdminPage<AdminCustomer>('customers', params);
}

export function getCustomer(id: number): Promise<AdminCustomerDetail> {
	return adminRequest({ url: `customers/${id}`, method: 'GET' });
}

export function updateCustomer(
	id: number,
	data: { name?: string | null; nickname?: string | null }
): Promise<{ customer: AdminCustomer }> {
	return adminRequest({ url: `customers/${id}`, method: 'PATCH', data });
}

export function updateCustomerStatus(
	id: number,
	status: CustomerStatus
): Promise<{ customer_id: number; status: CustomerStatus }> {
	return adminRequest({
		url: `customers/${id}/status`,
		method: 'PATCH',
		data: { status },
	});
}
