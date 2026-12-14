import { adminRequest, fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export type SubscriptionPlanStatus = 'draft' | 'published' | 'unpublished';

export interface AdminSubscriptionPlan {
	id: number;
	code: string;
	name: string;
	description: string | null;
	duration_label: string;
	duration_days: number | null;
	benefits: string[];
	display_price: string;
	currency: string;
	sort_order: number;
	status: SubscriptionPlanStatus;
	published_at: string | null;
	created_at: string;
}

export interface SaveSubscriptionPlanInput {
	code?: string;
	name: string;
	description: string | null;
	duration_label: string;
	duration_days: number | null;
	benefits: string[];
	display_price: number;
	currency: string;
	sort_order: number;
	status: SubscriptionPlanStatus;
}

export function getSubscriptionPlanPage(
	params: Record<string, unknown>
): Promise<AdminPage<AdminSubscriptionPlan>> {
	return fetchAdminPage<AdminSubscriptionPlan>('subscription-plans', params);
}

export function createSubscriptionPlan(
	data: SaveSubscriptionPlanInput & { code: string }
): Promise<AdminSubscriptionPlan> {
	return adminRequest({ url: 'subscription-plans', method: 'POST', data });
}

export function updateSubscriptionPlan(
	id: number,
	data: Omit<SaveSubscriptionPlanInput, 'code'>
): Promise<AdminSubscriptionPlan> {
	return adminRequest({ url: `subscription-plans/${id}`, method: 'PATCH', data });
}
