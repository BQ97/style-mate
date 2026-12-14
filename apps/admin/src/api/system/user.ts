import type { Result } from '@/utils/http/axios/types';
import { adminRequest } from '@/api/admin/request';

export interface AdminLoginCredentials {
	username: string;
	password: string;
}

export interface AdminManager {
	id?: number;
	name?: string | null;
	nickname?: string | null;
	mobile?: string | null;
	email?: string | null;
	permissions?: Array<{ label: string; value: string }>;
	[key: string]: unknown;
}

export interface AdminLoginData {
	access_token: string;
	token_type: 'Bearer';
	manager: AdminManager;
}

export interface AdminLogoutData {
	revoked: boolean;
}

/**
 * @description: 获取用户信息
 */
export function getUserInfo() {
	return adminRequest<{ manager: AdminManager }>({
		url: 'auth/profile',
		method: 'GET',
	});
}

/**
 * @description: 用户登录
 */
export function login(params: AdminLoginCredentials) {
	const res = adminRequest<Result<AdminLoginData>>(
		{
			url: 'auth/login',
			method: 'POST',
			data: params,
		},
		{
			isTransformResponse: false,
		}
	);
	return res;
}

/**
 * @description: 用户登出
 */
export function logout() {
	return adminRequest<AdminLogoutData>({
		url: 'auth/logout',
		method: 'POST',
	});
}
