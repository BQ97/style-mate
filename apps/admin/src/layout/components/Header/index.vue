<template>
	<div class="layout-header">
		<!--顶部菜单-->
		<div
			class="layout-header-left"
			v-if="state.navMode === 'horizontal' || (state.navMode === 'horizontal-mix' && mixMenu)"
		>
			<div class="logo" v-if="state.navMode === 'horizontal'">
				<img src="~@/assets/images/logo.png" alt="" />
				<h2 v-show="!collapsed" class="title">NaiveUiAdmin</h2>
			</div>
			<AsideMenu
				v-model:collapsed="collapsed"
				v-model:location="getMenuLocation"
				:inverted="getInverted"
				mode="horizontal"
			/>
		</div>
		<!--左侧菜单-->
		<div class="layout-header-left" v-else>
			<!-- 菜单收起 -->
			<div
				class="ml-1 layout-header-trigger layout-header-trigger-min"
				@click="() => $emit('update:collapsed', !collapsed)"
			>
				<n-icon size="18" v-if="collapsed">
					<MenuUnfoldOutlined />
				</n-icon>
				<n-icon size="18" v-else>
					<MenuFoldOutlined />
				</n-icon>
			</div>
			<!-- 刷新 -->
			<div
				class="mr-1 layout-header-trigger layout-header-trigger-min"
				v-if="state.headerSetting.isReload"
				@click="reloadPage"
			>
				<n-icon size="18">
					<ReloadOutlined />
				</n-icon>
			</div>
			<!-- 面包屑 -->
			<n-breadcrumb v-if="state.crumbsSetting.show">
				<template v-for="routeItem in breadcrumbList" :key="routeItem.name">
					<n-breadcrumb-item>
						<n-dropdown
							v-if="routeItem.children.length"
							:options="routeItem.children"
							@select="dropdownSelect"
						>
							<span class="link-text">
								<component
									v-if="state.crumbsSetting.showIcon && routeItem.meta.icon"
									:is="routeItem.meta.icon"
								/>
								{{ routeItem.meta.title }}
							</span>
						</n-dropdown>
						<span class="link-text" v-else>
							<component
								v-if="state.crumbsSetting.showIcon && routeItem.meta.icon"
								:is="routeItem.meta.icon"
							/>
							{{ routeItem.meta.title }}
						</span>
					</n-breadcrumb-item>
				</template>
			</n-breadcrumb>
		</div>
		<div class="layout-header-right">
			<!-- 个人中心 -->
			<div class="layout-header-trigger layout-header-trigger-min">
				<n-dropdown trigger="hover" @select="avatarSelect" :options="avatarOptions">
					<div class="avatar">
						<n-avatar round :src="userStore.avatar"></n-avatar>
						<div class="avatar-info">
							<span>
								{{ userStore.info?.nickname || userStore.info?.name || '' }}
							</span>
							<br />
							<span>{{ userStore.info?.mobile || '' }}</span>
						</div>
					</div>
				</n-dropdown>
			</div>
		</div>
	</div>
	<!--项目配置-->
	<ProjectSetting ref="drawerSetting" />
</template>

<script lang="ts">
import { useRouter, useRoute } from 'vue-router';
import components from './components';
import { NDialogProvider, useDialog, useMessage } from 'naive-ui';
import { TABS_ROUTES } from '@/store/mutation-types';
import { useUserStore } from '@/store/modules/user';
import { useAsyncRouteStore } from '@/store/modules/asyncRoute';
import ProjectSetting from './ProjectSetting.vue';
import { AsideMenu } from '@/layout/components/Menu';
import { useProjectSetting } from '@/hooks/setting/useProjectSetting';
import { storage } from '@/utils/Storage';

export default defineComponent({
	name: 'PageHeader',
	components: { ...components, NDialogProvider, ProjectSetting, AsideMenu },
	props: {
		collapsed: {
			type: Boolean,
		},
		inverted: {
			type: Boolean,
		},
	},
	setup(props) {
		const userStore = useUserStore();
		const asyncRouteStore = useAsyncRouteStore();
		const message = useMessage();
		const dialog = useDialog();
		const { navMode, navTheme, headerSetting, menuSetting, crumbsSetting } =
			useProjectSetting();

		const drawerSetting = ref();

		const state = reactive({
			fullscreenIcon: 'FullscreenOutlined',
			navMode: navMode,
			navTheme: navTheme,
			headerSetting: headerSetting,
			crumbsSetting: crumbsSetting,
		});

		const getInverted = computed(() => {
			const theme = unref(navTheme);
			return ['light', 'header-dark'].includes(theme) ? props.inverted : !props.inverted;
		});

		const mixMenu = computed(() => {
			return unref(menuSetting).mixMenu;
		});

		const getChangeStyle = computed(() => {
			const { collapsed } = props;
			const { minMenuWidth, menuWidth }: any = unref(menuSetting);
			return {
				left: collapsed ? `${minMenuWidth}px` : `${menuWidth}px`,
				width: `calc(100% - ${collapsed ? `${minMenuWidth}px` : `${menuWidth}px`})`,
			};
		});

		const getMenuLocation = computed(() => {
			return 'header';
		});

		const router = useRouter();
		const route = useRoute();

		const generator: any = (routerMap) => {
			return routerMap.map((item) => {
				const currentMenu = {
					...item,
					label: item.meta.title,
					key: item.name,
					disabled: item.path === '/',
				};
				// 是否有子菜单，并递归处理
				if (item.children && item.children.length > 0) {
					// Recursion
					currentMenu.children = generator(item.children, currentMenu);
				}
				return currentMenu;
			});
		};

		const breadcrumbList = computed(() => {
			return generator(route.matched);
		});

		const dropdownSelect = (key) => {
			router.push({ name: key });
		};

		// 刷新页面
		const reloadPage = () => {
			window.location.reload();
		};

		// 切换全屏图标
		const toggleFullscreenIcon = () =>
			(state.fullscreenIcon =
				document.fullscreenElement !== null
					? 'FullscreenExitOutlined'
					: 'FullscreenOutlined');

		// 监听全屏切换事件
		document.addEventListener('fullscreenchange', toggleFullscreenIcon);

		// 全屏切换
		const toggleFullScreen = () => {
			if (!document.fullscreenElement) {
				document.documentElement.requestFullscreen();
			} else {
				if (document.exitFullscreen) {
					document.exitFullscreen();
				}
			}
		};

		async function logoutFromCurrentSession() {
			try {
				await userStore.logout();
				message.success('成功退出登录');
			} catch {
				message.error('服务端退出失败，当前设备已清除登录状态');
			} finally {
				asyncRouteStore.resetRoutes(router);
				storage.remove(TABS_ROUTES);
				await router.replace(`/login?redirect=${encodeURIComponent(route.fullPath)}`);
			}
		}

		const avatarOptions = [
			{
				key: 1,
				label: '个人资料',
			},
			{
				label: '退出登录',
				key: 3,
			},
		];

		//头像下拉菜单
		const avatarSelect = (key) => {
			switch (key) {
				case 1:
					router.push({ name: 'system_profile' });
					break;
				case 3:
					dialog.info({
						title: '提示',
						content: '您确定要退出登录吗',
						positiveText: '确定',
						negativeText: '取消',
						onPositiveClick: async () => {
							await logoutFromCurrentSession();
						},
						onNegativeClick: () => {},
					});
					break;
			}
		};

		return {
			userStore,
			state,
			toggleFullScreen,
			route,
			dropdownSelect,
			avatarOptions,
			getChangeStyle,
			avatarSelect,
			breadcrumbList,
			reloadPage,
			drawerSetting,
			getInverted,
			getMenuLocation,
			mixMenu,
		};
	},
});
</script>

<style lang="less" scoped>
.layout-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 0;
	height: 64px;
	box-shadow: 0 1px 4px rgb(0 21 41 / 8%);
	transition: all 0.2s ease-in-out;
	width: 100%;
	z-index: 11;

	&-left {
		display: flex;
		align-items: center;

		.logo {
			display: flex;
			align-items: center;
			justify-content: center;
			height: 64px;
			line-height: 64px;
			overflow: hidden;
			white-space: nowrap;
			padding-left: 10px;

			img {
				width: auto;
				height: 32px;
				margin-right: 10px;
			}

			.title {
				margin-bottom: 0;
			}
		}

		:deep(.ant-breadcrumb span:last-child .link-text) {
			color: #515a6e;
		}

		.n-breadcrumb {
			display: inline-block;
		}

		&-menu {
			color: var(--text-color);
		}
	}

	&-right {
		display: flex;
		align-items: center;
		margin-right: 20px;

		.avatar {
			display: flex;
			align-items: center;
			height: 64px;
		}
		.avatar-info {
			padding-left: 10px;
			padding-right: 10px;
			font-size: 13px;
		}
		> * {
			cursor: pointer;
		}
	}

	&-trigger {
		display: inline-block;
		width: 64px;
		height: 64px;
		text-align: center;
		cursor: pointer;
		transition: all 0.2s ease-in-out;

		.n-icon {
			display: flex;
			align-items: center;
			height: 64px;
			line-height: 64px;
		}

		&:hover {
			background: hsla(0, 0%, 100%, 0.08);
		}

		.anticon {
			font-size: 16px;
			color: #515a6e;
		}
	}

	&-trigger-min {
		width: auto;
		padding: 0 12px;
	}
}

.layout-header-light {
	background: #fff;
	color: #515a6e;

	.n-icon {
		color: #515a6e;
	}

	.layout-header-left {
		:deep(.n-breadcrumb .n-breadcrumb-item:last-child .n-breadcrumb-item__link) {
			color: #515a6e;
		}
	}

	.layout-header-trigger {
		&:hover {
			background: #f8f8f9;
		}
	}
}

.layout-header-fix {
	position: fixed;
	top: 0;
	right: 0;
	left: 200px;
	z-index: 11;
}

//:deep(.menu-router-link) {
//  color: #515a6e;
//
//  &:hover {
//    color: #1890ff;
//  }
//}
</style>
