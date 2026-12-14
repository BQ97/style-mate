import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { createPinia, setActivePinia } from 'pinia';

const storedValues = new Map<string, string>();
const testStorage: Storage = {
	get length() {
		return storedValues.size;
	},
	clear() {
		storedValues.clear();
	},
	getItem(key) {
		return storedValues.get(key) ?? null;
	},
	key(index) {
		return [...storedValues.keys()][index] ?? null;
	},
	removeItem(key) {
		storedValues.delete(key);
	},
	setItem(key, value) {
		storedValues.set(key, String(value));
	},
};

const loginMock = vi.fn();
const getUserInfoMock = vi.fn();
const logoutMock = vi.fn();

vi.mock('@/api/system/user', () => ({
	getUserInfo: getUserInfoMock,
	login: loginMock,
	logout: logoutMock,
}));

vi.mock('@/router', () => ({
	default: {
		currentRoute: { value: { name: 'Login' } },
		replace: vi.fn(),
	},
}));

describe('admin authentication store', () => {
	beforeEach(() => {
		vi.stubGlobal('localStorage', testStorage);
		storedValues.clear();
		vi.clearAllMocks();
		setActivePinia(createPinia());
	});

	it('stores the single Bearer access token and manager after successful login', async () => {
		loginMock.mockResolvedValue({
			ret: 200,
			data: {
				access_token: 'access-token',
				token_type: 'Bearer',
				manager: { id: 1, name: '管理员', permissions: [] },
			},
			msg: 'ok',
		});
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();

		await userStore.login({ username: 'admin@example.com', password: 'secret' });

		expect(userStore.token).toBe('access-token');
		expect(userStore.info).toMatchObject({ id: 1, name: '管理员' });
		expect([...storedValues.keys()].some((key) => key.endsWith('ACCESS-TOKEN'))).toBe(true);
		expect([...storedValues.keys()].some((key) => key.endsWith('REFRESH-TOKEN'))).toBe(false);
	});

	it('does not set an access token after rejected credentials', async () => {
		loginMock.mockResolvedValue({
			ret: 400,
			data: null,
			msg: '手机号/邮箱或密码错误',
		});
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();

		await userStore.login({ username: 'admin@example.com', password: 'wrong' });

		expect(userStore.token).toBe('');
		expect(userStore.info).toBeNull();
	});

	it('restores manager data from the authenticated profile endpoint', async () => {
		getUserInfoMock.mockResolvedValue({
			manager: { id: 3, nickname: '管理员昵称', permissions: [] },
		});
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();

		await userStore.GetInfo();

		expect(userStore.info).toMatchObject({ id: 3, nickname: '管理员昵称' });
		expect(userStore.username).toBe('管理员昵称');
	});

	it('clears local auth state even when server logout fails', async () => {
		logoutMock.mockRejectedValue(new Error('network failure'));
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();
		userStore.setToken('access-token');
		userStore.setUserInfo({ id: 5, name: '管理员' });

		await expect(userStore.logout()).rejects.toThrow('network failure');

		expect(userStore.token).toBe('');
		expect(userStore.info).toBeNull();
		expect([...storedValues.keys()].some((key) => key.endsWith('ACCESS-TOKEN'))).toBe(false);
	});

	it('requires the server to confirm token revocation', async () => {
		logoutMock.mockResolvedValue({ revoked: false });
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();
		userStore.setToken('access-token');

		await expect(userStore.logout()).rejects.toThrow('未撤销');

		expect(userStore.token).toBe('');
	});

	it('accepts a confirmed server revocation', async () => {
		logoutMock.mockResolvedValue({ revoked: true });
		const { useUserStore } = await import('../src/store/modules/user');
		const userStore = useUserStore();
		userStore.setToken('access-token');

		await expect(userStore.logout()).resolves.toBeUndefined();

		expect(userStore.token).toBe('');
	});
});
