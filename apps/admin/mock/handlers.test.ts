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
	it.each(['13800000001', 'admin@example.com'])(
		'logs in using the documented username field: %s',
		async (username) => {
			const response = await handleMockRequest(
				request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/login`, {
					body: { username, password: '123456' },
				})
			);

			expect(response?.body).toMatchObject({
				ret: 200,
				data: {
					access_token: 'mock-access-admin',
					token_type: 'Bearer',
					manager: { mobile: '13800000001' },
				},
			});
			expect(response?.body).not.toHaveProperty('data.refresh_token');
		}
	);

	it.each([
		[{ username: '', password: '123456' }, 422],
		[{ username: 'admin@example.com', password: 'wrong' }, 400],
	])('rejects invalid login input', async (body, ret) => {
		const response = await handleMockRequest(
			request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/login`, { body })
		);
		expect(response?.body).toMatchObject({ ret, data: null });
	});

	it('recovers the current manager and revokes the access token on logout', async () => {
		const headers = { authorization: 'Bearer mock-access-admin' };
		const profile = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/profile`, { headers })
		);
		const logout = await handleMockRequest(
			request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/logout`, { headers })
		);

		expect(profile?.body).toMatchObject({
			ret: 200,
			data: { manager: { id: 1, mobile: '13800000001' } },
		});
		expect(logout?.body).toMatchObject({ ret: 200, data: { revoked: true } });
	});

	it('rejects profile and logout requests without an access token', async () => {
		const profile = await handleMockRequest(
			request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/profile`)
		);
		const logout = await handleMockRequest(
			request('POST', `${DEFAULT_MOCK_CONTEXT.apiPrefix}/auth/logout`)
		);

		expect(profile?.body).toMatchObject({ ret: 401 });
		expect(logout?.body).toMatchObject({ ret: 401 });
	});

	it('reads and updates only the documented administrator profile fields', async () => {
		const path = `${DEFAULT_MOCK_CONTEXT.apiPrefix}/system/profile`;
		const headers = { authorization: 'Bearer mock-access-admin' };
		const updated = await handleMockRequest(
			request('PATCH', path, {
				headers,
				body: { nickname: '管理员测试' },
			})
		);
		const reloaded = await handleMockRequest(request('GET', path, { headers }));

		expect(updated?.body).toMatchObject({
			ret: 200,
			data: { admin: { id: 1, nickname: '管理员测试', mobile: '13800000001' } },
		});
		expect(reloaded?.body).toMatchObject({
			data: { admin: { nickname: '管理员测试' } },
		});
	});

	it('accepts authenticated uploads', async () => {
		const response = await handleMockRequest(
			request('POST', DEFAULT_MOCK_CONTEXT.uploadUrl, {
				headers: { authorization: 'Bearer mock-access-admin' },
			})
		);

		expect(response?.body).toMatchObject({
			ret: 200,
			data: { url: '/uploads/mock-upload.png' },
		});
	});

	it('does not expose legacy refresh, check-login, or password-change endpoints', async () => {
		const legacyEndpoints = ['/common/refreshToken', '/common/checkLogin', '/system/changePwd'];
		for (const endpoint of legacyEndpoints) {
			const response = await handleMockRequest(
				request('GET', `${DEFAULT_MOCK_CONTEXT.apiPrefix}${endpoint}`)
			);
			expect(response).toBeNull();
		}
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
