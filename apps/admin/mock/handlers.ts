export interface MockRequest {
	method: string;
	path: string;
	headers: Record<string, string | string[] | undefined>;
	body?: unknown;
}

export interface MockResponse {
	status: number;
	body: unknown;
}

export interface MockContext {
	apiPrefix: string;
	uploadUrl: string;
}

interface Result<T = unknown> {
	ret: number;
	data: T;
	msg: string;
}

interface MockPermission {
	label: string;
	value: string;
}

interface MockLoginBody {
	username?: string;
	password?: string;
}

export const DEFAULT_MOCK_CONTEXT: MockContext = {
	apiPrefix: '/api/admin',
	uploadUrl: '/api/admin/system/upload',
};

const adminPermissions: MockPermission[] = [{ label: '工作台', value: 'dashboard_index' }];

const mockProfile: { name: string | null; nickname: string | null } = {
	name: '管理员',
	nickname: '演示管理员',
};

function success<T>(data: T): MockResponse {
	return {
		status: 200,
		body: {
			ret: 200,
			data,
			msg: 'ok',
		} satisfies Result<T>,
	};
}

function failure(msg: string, ret = 400, status = 200): MockResponse {
	return {
		status,
		body: {
			ret,
			data: null,
			msg,
		} satisfies Result<null>,
	};
}

function getHeader(headers: MockRequest['headers'], name: string): string {
	const value = headers[name] ?? headers[name.toLowerCase()];
	return Array.isArray(value) ? (value[0] ?? '') : (value ?? '');
}

function getAccessToken(headers: MockRequest['headers']): string {
	const authorization = getHeader(headers, 'authorization');
	return authorization.replace(/^Bearer\s+/i, '');
}

function hasMockAccessToken(token: string): boolean {
	return token === 'mock-access-admin';
}

function getUserInfo() {
	return {
		id: 1,
		...mockProfile,
		mobile: '13800000001',
		email: 'admin@example.com',
		permissions: adminPermissions,
	};
}

function normalizeEndpoint(path: string, apiPrefix: string): string | null {
	const normalizedPrefix = apiPrefix.replace(/\/+$/, '');
	if (!path.startsWith(normalizedPrefix)) {
		return null;
	}
	return path.slice(normalizedPrefix.length).replace(/^\/+|\/+$/g, '');
}

export async function handleMockRequest(
	request: MockRequest,
	context: MockContext = DEFAULT_MOCK_CONTEXT
): Promise<MockResponse | null> {
	const method = request.method.toUpperCase();
	const path = request.path.split('?')[0].replace(/\/+$/, '') || '/';

	if (path === context.uploadUrl.replace(/\/+$/, '')) {
		if (method !== 'POST') {
			return failure('上传接口不支持当前请求方法', 405, 405);
		}
		if (!getAccessToken(request.headers)) {
			return failure('登录已失效，请重新登录', 401);
		}
		return success({
			url: '/uploads/mock-upload.png',
		});
	}

	const endpoint = normalizeEndpoint(path, context.apiPrefix);
	if (!endpoint) {
		return null;
	}

	if (endpoint === 'auth/login') {
		if (method !== 'POST') {
			return failure('登录接口不支持当前请求方法', 405, 405);
		}

		const body = (request.body ?? {}) as MockLoginBody;
		if (!body.username || !body.password) {
			return failure('请输入手机号或邮箱及密码', 422);
		}
		if (
			!['admin@example.com', '13800000001'].includes(body.username) ||
			body.password !== '123456'
		) {
			return failure('手机号/邮箱或密码错误');
		}
		return success({
			access_token: 'mock-access-admin',
			token_type: 'Bearer',
			manager: getUserInfo(),
		});
	}

	if (endpoint === 'auth/profile') {
		if (!hasMockAccessToken(getAccessToken(request.headers))) {
			return failure('登录已失效，请重新登录', 401);
		}
		return success({ manager: getUserInfo() });
	}

	if (endpoint === 'auth/logout') {
		if (!hasMockAccessToken(getAccessToken(request.headers))) {
			return failure('登录已失效，请重新登录', 401);
		}
		return success({ revoked: true });
	}

	if (endpoint === 'system/profile') {
		if (!hasMockAccessToken(getAccessToken(request.headers))) {
			return failure('登录已失效，请重新登录', 401);
		}
		if (method === 'GET') {
			const { id, name, nickname, mobile } = getUserInfo();
			return success({ admin: { id, name, nickname, mobile } });
		}
		if (method === 'PATCH') {
			const body = (request.body ?? {}) as { name?: unknown; nickname?: unknown };
			for (const field of ['name', 'nickname'] as const) {
				const value = body[field];
				if (
					value !== undefined &&
					value !== null &&
					(typeof value !== 'string' || value.length > 100)
				) {
					return failure(`${field} 格式无效`, 422);
				}
			}
			if ('name' in body) {
				if (typeof body.name === 'string' || body.name === null) {
					mockProfile.name = body.name;
				}
			}
			if ('nickname' in body) {
				if (typeof body.nickname === 'string' || body.nickname === null) {
					mockProfile.nickname = body.nickname;
				}
			}
			const { id, mobile } = getUserInfo();
			return success({
				admin: {
					id,
					name: mockProfile.name,
					nickname: mockProfile.nickname,
					mobile,
				},
			});
		}
	}

	return null;
}
