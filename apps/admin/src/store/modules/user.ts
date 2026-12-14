import { defineStore } from 'pinia';
import { storage } from '@/utils/Storage';
import { store } from '@/store';
import { ACCESS_TOKEN, CURRENT_USER } from '@/store/mutation-types';
import { ResultEnum } from '@/enums/httpEnum';
import { getImgUrl } from '@/utils/index';
import {
	getUserInfo,
	login,
	logout,
	type AdminLoginCredentials,
	type AdminManager,
} from '@/api/system/user';

storage.remove('REFRESH-TOKEN');

const cachedUserInfo = storage.get(CURRENT_USER);
if (cachedUserInfo && typeof cachedUserInfo === 'object') {
	const legacyTokenKeys = ['token', 'access_token', 'refresh_token'];
	if (legacyTokenKeys.some((key) => key in cachedUserInfo)) {
		const userInfo = { ...cachedUserInfo };
		legacyTokenKeys.forEach((key) => delete userInfo[key]);
		storage.set(CURRENT_USER, userInfo);
	}
}

type permissionsType = Array<{
	label: string;
	value: string;
}>;

export interface IUserState {
	token: string;
	username: string;
	welcome: string;
	avatar: string;
	create_time: string;
	permissions: permissionsType;
	info: AdminManager | null;
	tokenExpireModal: boolean;
}

function getPermissions(value: unknown): permissionsType {
	if (!Array.isArray(value)) {
		return [];
	}

	return value.filter(
		(permission): permission is { label: string; value: string } =>
			typeof permission?.label === 'string' && typeof permission?.value === 'string'
	);
}

export const useUserStore = defineStore('app-user', {
	state: (): IUserState => ({
		token: storage.get(ACCESS_TOKEN, ''),
		username: '',
		welcome: '',
		avatar: '',
		create_time: '',
		permissions: [],
		info: storage.get(CURRENT_USER, null),
		tokenExpireModal: false,
	}),
	getters: {
		getToken(): string {
			return this.token;
		},
		getAvatar(): string {
			return this.avatar;
		},
		getNickname(): string {
			return this.username;
		},
		getPermissions(): permissionsType {
			return this.permissions;
		},
		getUserInfo(): AdminManager | null {
			return this.info;
		},
	},
	actions: {
		setToken(token: string) {
			storage.set(ACCESS_TOKEN, token);
			this.token = token;
		},
		setAvatar(avatar: string) {
			this.avatar = getImgUrl(avatar);
		},
		setPermissions(permissions: unknown) {
			this.permissions = getPermissions(permissions);
		},
		setUserInfo(info: AdminManager | null) {
			if (info) {
				storage.set(CURRENT_USER, info);
			} else {
				storage.remove(CURRENT_USER);
			}
			const avatarUrl = info?.avatar_url;
			if (typeof avatarUrl === 'string') {
				this.setAvatar(avatarUrl);
			} else {
				this.avatar = '';
			}
			this.username =
				(typeof info?.nickname === 'string' && info.nickname) ||
				(typeof info?.name === 'string' && info.name) ||
				(typeof info?.username === 'string' && info.username) ||
				'';
			this.info = info;
		},
		// 登录
		async login(params: AdminLoginCredentials) {
			const response = await login(params);
			const { data: result, ret } = response;
			if (ret === ResultEnum.SUCCESS) {
				if (!result?.access_token || result.token_type !== 'Bearer' || !result.manager) {
					throw new Error('登录接口返回的管理员凭证格式无效');
				}
				this.setToken(result.access_token);
				this.setUserInfo(result.manager);
				this.setPermissions(result.manager.permissions);
			}
			return response;
		},

		// 获取用户信息
		async GetInfo() {
			const response = await getUserInfo();
			if (!response.manager || typeof response.manager !== 'object') {
				throw new Error('管理员资料接口返回格式无效');
			}
			const userInfo = response.manager;
			this.setPermissions(userInfo.permissions);
			this.setUserInfo(userInfo);
			return userInfo;
		},

		showTokenExpireModal(callback: Function) {
			if (this.tokenExpireModal) {
				return null;
			}

			this.tokenExpireModal = true;

			window.$dialog.warning({
				title: '提示',
				content: '登录身份已失效，请重新登录!',
				positiveText: '确定',
				closable: false,
				maskClosable: false,
				onPositiveClick: () => {
					storage.clear();
					callback();
				},
				onNegativeClick: () => {},
			});

			return null;
		},

		clearAuth() {
			storage.remove(ACCESS_TOKEN);
			storage.remove(CURRENT_USER);
			storage.remove('REFRESH-TOKEN');
			this.token = '';
			this.username = '';
			this.welcome = '';
			this.avatar = '';
			this.create_time = '';
			this.permissions = [];
			this.info = null;
			this.tokenExpireModal = false;
		},

		// 登出
		async logout() {
			try {
				const response = await logout();
				if (response.revoked !== true) {
					throw new Error('服务端未撤销当前管理员访问令牌');
				}
			} finally {
				this.clearAuth();
			}
		},
	},
});

// Need to be used outside the setup
export function useUserStoreWidthOut() {
	return useUserStore(store);
}
