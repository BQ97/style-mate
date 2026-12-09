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
	apiPrefix: '/api/ohh-naive-admin/admin_',
	uploadUrl: '/upload/ohh-naive-admin/admin_system/upload',
};

const adminPermissions: MockPermission[] = [
	{ label: '工作台', value: 'dashboard_index' },
	{ label: '系统管理', value: 'system_manage' },
	{ label: '富文本编辑', value: 'system_editor' },
	{ label: '用户管理', value: 'system_user' },
];

const operatorPermissions: MockPermission[] = [
	{ label: '工作台', value: 'dashboard_index' },
	{ label: '富文本编辑', value: 'system_editor' },
];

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

function getRoleByToken(token: string): 'admin' | 'operator' | null {
	if (token === 'mock-access-admin' || token.startsWith('mock-access-admin-refreshed-')) {
		return 'admin';
	}
	if (token === 'mock-access-operator' || token.startsWith('mock-access-operator-refreshed-')) {
		return 'operator';
	}
	return null;
}

function getPermissions(role: 'admin' | 'operator'): MockPermission[] {
	return role === 'admin' ? adminPermissions : operatorPermissions;
}

function getUserInfo(role: 'admin' | 'operator') {
	const permissions = getPermissions(role);
	return {
		id: role === 'admin' ? 1 : 2,
		name: role === 'admin' ? '管理员' : '运营人员',
		username: role,
		mobile: role === 'admin' ? '13800000001' : '13800000002',
		avatar_url: '',
		permissions,
		menus: permissions,
		roles: [role],
		create_time: '2026-01-01 00:00:00',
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

	if (endpoint === 'common/login') {
		if (method !== 'POST') {
			return failure('登录接口不支持当前请求方法', 405, 405);
		}

		const body = (request.body ?? {}) as MockLoginBody;
		const role =
			body.username === 'admin'
				? 'admin'
				: body.username === 'operator'
					? 'operator'
					: null;
		if (!role || body.password !== '123456') {
			return failure('用户名或密码错误');
		}

		const user = getUserInfo(role);
		return success({
			...user,
			token: `mock-access-${role}`,
			refresh_token: `mock-refresh-${role}`,
		});
	}

	if (endpoint === 'common/checkLogin') {
		const role = getRoleByToken(getAccessToken(request.headers));
		return success(Boolean(role));
	}

	if (endpoint === 'common/refreshToken') {
		const refreshToken = getAccessToken(request.headers);
		const role =
			refreshToken === 'mock-refresh-admin'
				? 'admin'
				: refreshToken === 'mock-refresh-operator'
					? 'operator'
					: null;
		if (!role) {
			return failure('刷新凭证已失效，请重新登录', 401);
		}
		return success(`mock-access-${role}-refreshed-${Date.now()}`);
	}

	if (endpoint === 'System/getUserinfo') {
		const role = getRoleByToken(getAccessToken(request.headers));
		if (!role) {
			return failure('登录已失效，请重新登录', 401);
		}
		return success(getUserInfo(role));
	}

	if (endpoint === 'system/changePwd') {
		if (!getRoleByToken(getAccessToken(request.headers))) {
			return failure('登录已失效，请重新登录', 401);
		}
		return success(true);
	}

	if (endpoint === 'system/logout') {
		return success(true);
	}

	return null;
}
