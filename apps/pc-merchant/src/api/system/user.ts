import { http } from '@/utils/http/axios';
import { Result as BasicResponseModel } from '@/utils/http/axios/types';

/**
 * @description: 获取用户信息
 */
export function getUserInfo() {
	return http.request({
		url: 'System/getUserinfo',
		method: 'GET',
	});
}

/**
 * @description: 用户登录
 */
export function login(params) {
	const res = http.request<BasicResponseModel>(
		{
			url: 'common/login',
			method: 'POST',
			params,
		},
		{
			isTransformResponse: false,
		}
	);
	return res;
}

/**
 * @description: 用户修改密码
 */
export function changePassword(params) {
	return http.request({
		url: `system/changePwd`,
		method: 'POST',
		params,
	});
}

/**
 * @description: 用户登出
 */
export function logout() {
	return http.request({
		url: 'system/logout',
		method: 'POST',
	});
}

/**
 * @description: 刷新token
 */
let refreshTokenPromise: Promise<string> | undefined = undefined;
export function refreshToken() {
	if (refreshTokenPromise) return refreshTokenPromise;
	refreshTokenPromise = new Promise((resolve, reject) => {
		http.request(
			{
				url: 'common/refreshToken',
				method: 'GET',
			},
			{
				isRefreshToken: true,
			}
		)
			.then((res) => resolve(res))
			.catch((err) => reject(err))
			.finally(() => {
				refreshTokenPromise = undefined;
			});
	});
	return refreshTokenPromise;
}

export function checkLogin() {
	return http.request<boolean>({
		url: 'common/checkLogin',
		method: 'GET',
	});
}
