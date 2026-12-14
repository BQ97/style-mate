import type { RouteRecordRaw } from 'vue-router';
import { isNavigationFailure, Router } from 'vue-router';
import { useUserStoreWidthOut } from '@/store/modules/user';
import { useAsyncRouteStoreWidthOut } from '@/store/modules/asyncRoute';
import { ACCESS_TOKEN } from '@/store/mutation-types';
import { storage } from '@/utils/Storage';
import { PageEnum } from '@/enums/pageEnum';
import { ErrorPageRoute } from '@/router/base';
import type { AdminManager } from '@/api/system/user';

const LOGIN_PATH = PageEnum.BASE_LOGIN;

const whitePathList: string[] = [LOGIN_PATH]; // no redirect whitelist

export function createRouterGuards(router: Router) {
	const userStore = useUserStoreWidthOut();
	const asyncRouteStore = useAsyncRouteStoreWidthOut();
	router.beforeEach(async (to, from) => {
		const Loading = window['$loading'] || null;
		Loading?.start();
		if (from.path === LOGIN_PATH) {
			if (to.name === 'errorPage') {
				return PageEnum.BASE_HOME;
			}
		}

		// Whitelist can be directly entered
		if (whitePathList.includes(to.path)) {
			return true;
		}

		const token = storage.get(ACCESS_TOKEN);

		if (!token) {
			// You can access without permissions. You need to set the routing meta.ignoreAuth to true
			if (to.meta.ignoreAuth) {
				return true;
			}
			// redirect login page
			const redirectData: { path: string; replace: boolean; query?: Recordable<string> } = {
				path: LOGIN_PATH,
				replace: true,
			};
			if (to.path) {
				redirectData.query = {
					...redirectData.query,
					redirect: to.path,
				};
			}
			return redirectData;
		}

		if (asyncRouteStore.getIsDynamicAddedRoute) {
			return true;
		}

		let userInfo: AdminManager;
		try {
			userInfo = await userStore.GetInfo();
		} catch {
			Loading?.finish();
			return false;
		}

		const routes = await asyncRouteStore.generateRoutes(userInfo);

		// 动态添加可访问路由表
		routes.forEach((item) => {
			router.addRoute(item as unknown as RouteRecordRaw);
		});

		//添加404
		const isErrorPage = router
			.getRoutes()
			.findIndex((item) => item.name === ErrorPageRoute.name);
		if (isErrorPage === -1) {
			router.addRoute(ErrorPageRoute as unknown as RouteRecordRaw);
		}

		const redirectPath = (from.query.redirect || to.path) as string;
		const redirect = decodeURIComponent(redirectPath);
		const nextData = to.path === redirect ? { ...to, replace: true } : { path: redirect };
		asyncRouteStore.setDynamicAddedRoute(true);
		Loading?.finish();
		return nextData;
	});

	router.afterEach((to, _, failure) => {
		document.title = (to?.meta?.title as string) || document.title;
		if (isNavigationFailure(failure)) {
			//console.log('failed navigation', failure)
		}
		const asyncRouteStore = useAsyncRouteStoreWidthOut();
		// 在这里设置需要缓存的组件名称
		const keepAliveComponents = asyncRouteStore.keepAliveComponents;
		const currentComName: any = to.matched.find((item) => item.name == to.name)?.name;
		if (currentComName && !keepAliveComponents.includes(currentComName) && to.meta?.keepAlive) {
			// 需要缓存的组件
			keepAliveComponents.push(currentComName);
		} else if (!to.meta?.keepAlive || to.name == 'Redirect') {
			// 不需要缓存的组件
			const index = asyncRouteStore.keepAliveComponents.findIndex(
				(name) => name == currentComName
			);
			if (index != -1) {
				keepAliveComponents.splice(index, 1);
			}
		}
		asyncRouteStore.setKeepAliveComponents(keepAliveComponents);
		window['$loading']?.finish();
	});

	router.onError((error) => {
		console.log(error, '路由错误');
	});
}
