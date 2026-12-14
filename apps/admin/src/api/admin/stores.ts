import { adminRequest, fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export type StoreStatus = 'active' | 'disabled';

export interface StoreManagerInput {
	manager_name?: string | null;
	manager_mobile?: string | null;
}

export interface AdminStore {
	id: number;
	name: string;
	status: StoreStatus;
	manager_employee_id: number | null;
	manager: { name: string | null; mobile: string | null } | null;
	subscription?: { plan: string | null; expires_at: string } | null;
	active_members_count: number;
	created_at: string;
}

export function getStorePage(params: Record<string, unknown>): Promise<AdminPage<AdminStore>> {
	return fetchAdminPage<AdminStore>('stores', params);
}

export function createStore(
	data: { name: string } & StoreManagerInput
): Promise<{ store: AdminStore }> {
	return adminRequest({ url: 'stores', method: 'POST', data });
}

export function updateStore(
	id: number,
	data: { name: string } & StoreManagerInput
): Promise<{ store: AdminStore }> {
	return adminRequest({ url: `stores/${id}`, method: 'PATCH', data });
}

export function updateStoreStatus(id: number, status: StoreStatus): Promise<unknown> {
	return adminRequest({ url: `stores/${id}/status`, method: 'PATCH', data: { status } });
}
