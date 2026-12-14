import { adminRequest, fetchAdminPage } from './request';
import type { AdminPage } from '@/utils/adminApi';

export function getAdminAiTaskPage(
	params: Record<string, string | number>
): Promise<AdminPage<unknown>> {
	return fetchAdminPage<unknown>('ai-tasks', params);
}

export function getAdminAiTask(taskId: number): Promise<unknown> {
	return adminRequest(
		{
			url: `ai-tasks/${taskId}`,
			method: 'GET',
		},
		{ isShowMessage: false }
	);
}

export function getAdminAiConfig(): Promise<unknown> {
	return adminRequest(
		{
			url: 'ai-config',
			method: 'GET',
		},
		{ isShowMessage: false }
	);
}
