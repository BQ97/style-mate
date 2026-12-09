import { describe, expect, it } from 'vite-plus/test';
import { configMockPlugin } from '../build/vite/plugin/mock';
import { DEFAULT_MOCK_CONTEXT, handleMockRequest, type MockRequest } from './handlers';

function request(
	method: string,
	path: string,
	options: Partial<Pick<MockRequest, 'body' | 'headers'>> = {}
): MockRequest {
	return {
		method,
		path,
		headers: options.headers ?? {},
		body: options.body,
	};
}

describe('mock request handlers', () => {
	it('logs in an administrator and returns dual tokens', async () => {
		const response = await handleMockRequest(
			request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/login`, {
				body: { username: 'admin', password: '123456' },
			})
		);

		expect(response?.status).toBe(200);
		expect(response?.body).toMatchObject({
			ret: 200,
			data: {
				token: 'mock-access-admin',
				refresh_token: 'mock-refresh-admin',
				permissions: expect.arrayContaining([
					expect.objectContaining({ value: 'system_manage' }),
				]),
			},
		});
	});

	it('rejects invalid credentials', async () => {
		const response = await handleMockRequest(
			request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/login`, {
				body: { username: 'admin', password: 'wrong' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 400,
			data: null,
			msg: '用户名或密码错误',
		});
	});

	it('uses a narrower permission set for the operator account', async () => {
		const response = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}System/getUserinfo`, {
				headers: { authorization: 'mock-access-operator' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 200,
			data: {
				username: 'operator',
				permissions: [
					{ label: '工作台', value: 'dashboard_index' },
					{ label: '富文本编辑', value: 'system_editor' },
				],
			},
		});
	});

	it('rejects user info requests without a valid access token', async () => {
		const response = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}System/getUserinfo`)
		);

		expect(response?.body).toMatchObject({
			ret: 401,
			msg: '登录已失效，请重新登录',
		});
	});

	it('refreshes an administrator token', async () => {
		const response = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/refreshToken`, {
				headers: { authorization: 'mock-refresh-admin' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 200,
			data: expect.stringMatching(/^mock-access-admin-refreshed-\d+$/),
		});
	});

	it('rejects an invalid refresh token', async () => {
		const response = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/refreshToken`, {
				headers: { authorization: 'invalid-refresh-token' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 401,
			msg: '刷新凭证已失效，请重新登录',
		});
	});

	it('reports login state consistently', async () => {
		const loggedIn = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/checkLogin`, {
				headers: { authorization: 'mock-access-admin' },
			})
		);
		const loggedOut = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}common/checkLogin`)
		);

		expect(loggedIn?.body).toMatchObject({ ret: 200, data: true });
		expect(loggedOut?.body).toMatchObject({ ret: 200, data: false });
	});

	it('accepts authenticated uploads', async () => {
		const response = await handleMockRequest(
			request('POST', DEFAULT_MOCK_CONTEXT.uploadUrl, {
				headers: { authorization: 'mock-access-admin' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 200,
			data: { url: '/uploads/mock-upload.png' },
		});
	});

	it('ignores requests outside the configured mock endpoints', async () => {
		const response = await handleMockRequest(request('GET', '/api/unrelated'));
		expect(response).toBeNull();
	});

	it('is enabled only in serve mode when the mock flag is true', () => {
		type MockViteEnv = Parameters<typeof configMockPlugin>[0];
		const enabledEnv = {
			VITE_USE_MOCK: true,
			VITE_GLOB_API_URL: '/api',
			VITE_GLOB_API_URL_PREFIX: '/mock_',
			VITE_GLOB_UPLOAD_URL: '/upload/mock',
			VITE_MOCK_DELAY: 0,
		} as MockViteEnv;

		expect(configMockPlugin(enabledEnv, false)).toHaveLength(1);
		expect(configMockPlugin(enabledEnv, true)).toHaveLength(0);
		expect(configMockPlugin({ ...enabledEnv, VITE_USE_MOCK: false }, false)).toHaveLength(0);
	});
});
