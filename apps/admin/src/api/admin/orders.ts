import { fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export type PaymentOrderStatus = 'pending' | 'paid' | 'failed';

export interface AdminPaymentOrder {
	id: number;
	status: PaymentOrderStatus;
	amount: string;
	currency: string;
	snapshot: { name?: string; code?: string };
	created_at: string;
	paid_at: string | null;
	store: { id: number; name: string };
	created_by_employee: { id: number; name: string | null; nickname: string | null };
	attempts_count: number;
	latest_attempt: {
		attempt_number: number;
		provider: string;
		status: string;
		error_code: string | null;
		created_at: string;
	} | null;
}

export function getPaymentOrderPage(
	params: Record<string, unknown>
): Promise<AdminPage<AdminPaymentOrder>> {
	return fetchAdminPage<AdminPaymentOrder>('payment-orders', params);
}
