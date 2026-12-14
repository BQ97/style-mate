import { adminRequest } from './request';

export function getAdminDashboardOverview(): Promise<Record<string, unknown>> {
	return adminRequest({
		url: 'dashboard/overview',
		method: 'GET',
	});
}
