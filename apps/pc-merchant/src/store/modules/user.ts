import { defineStore } from 'pinia';
import { storage } from '@/utils/Storage';
import { store } from '@/store';
import { ACCESS_TOKEN, CURRENT_USER, REFRESH_TOKEN } from '@/store/mutation-types';
import { ResultEnum } from '@/enums/httpEnum';
import { getImgUrl } from '@/utils/index';
import { getUserInfo, login, logout, refreshToken } from '@/api/system/user';
import { createDiscreteApi } from 'naive-ui';

const { dialog } = createDiscreteApi(['dialog']);

type permissionsType = Array<{
	label: string;
	value: string;
}>;

export interface IUserState {
	token: string;
	refresh_token: string;
	username: string;
	welcome: string;
	avatar: string;
	create_time: string;
	permissions: permissionsType;
	info: any;
	tokenExpireModal: boolean;
}

export const useUserStore = defineStore('app-user', {
	state: (): IUserState => ({
		token: storage.get(ACCESS_TOKEN, ''),
		refresh_token: storage.get(REFRESH_TOKEN, ''),
		username: '',
		welcome: '',
		avatar: '',
		create_time: '',
		permissions: [],
		info: storage.get(CURRENT_USER, {}),
		tokenExpireModal: false,
	}),
	getters: {
		getToken(): string {
			return this.token;
		},
		getRefreshToken(): string {
			return this.refresh_token;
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
		getUserInfo(): object {
			return this.info;
		},
	},
	actions: {
		setToken(token: string) {
			storage.set(ACCESS_TOKEN, token);
			this.token = token;
		},
		setRefresh(refresh_token: string) {
			storage.set(REFRESH_TOKEN, refresh_token, 3600 * 24 * 30);
			this.refresh_token = refresh_token;
		},
		setAvatar(avatar: string) {
			this.avatar = getImgUrl(avatar);
		},
		setPermissions(permissions: permissionsType) {
			this.permissions = permissions;
		},
		setUserInfo(info) {
			storage.set(CURRENT_USER, info);
			this.setAvatar(info?.avatar_url);
			this.username = info?.name;
			this.info = info;
		},
		// 登录
		async login(params) {
			try {
				const response = await login(params);
				const { data: result, ret } = response;
				if (ret === ResultEnum.SUCCESS) {
					this.setToken(result.token);
					this.setRefresh(result.refresh_token);
					this.setUserInfo(result);
					this.setPermissions(result.menus);
				}
				return Promise.resolve(response);
			} catch (e) {
				return Promise.reject(e);
			}
		},

		// 获取用户信息
		async GetInfo() {
			const res = await getUserInfo();
			if (!res) {
				return false;
			}
			this.setPermissions(res.permissions);
			this.setUserInfo(res);
			return res;
		},

		showTokenExpireModal(callback: Function) {
			if (this.tokenExpireModal) {
				return null;
			}

			this.tokenExpireModal = true;

			dialog.warning({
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

		// 登出
		async logout() {
			this.setPermissions([]);
			this.setUserInfo(null);
			await logout();
			storage.clear();
			return '';
		},

		// 刷新token
		async refreshToken() {
			const token = await refreshToken();
			if (!token) {
				throw new Error('刷新token失败');
			}
			this.setToken(token);
			const userInfo = await this.GetInfo();
			if (!userInfo) {
				throw new Error('刷新后获取用户信息失败');
			}
			return token;
		},
	},
});

// Need to be used outside the setup
export function useUserStoreWidthOut() {
	return useUserStore(store);
}
