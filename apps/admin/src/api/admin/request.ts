import type { AxiosRequestConfig } from 'axios';
import { http } from '@/utils/http/axios';
import type { AdminPage } from '@/utils/adminApi';
import { parseAdminPage } from '@/utils/adminApi';
import type { RequestOptions } from '@/utils/http/axios/types';

export function adminRequest<T>(
	config: AxiosRequestConfig,
	options: RequestOptions = {}
): Promise<T> {
	return http.request<T>(config, {
		...options,
		joinTime: false,
	});
}

export async function fetchAdminPage<T>(
	url: string,
	params: Record<string, unknown>
): Promise<AdminPage<T>> {
	const result = await adminRequest<unknown>({
		url,
		method: 'GET',
		params,
	});
	return parseAdminPage<T>(result);
}
