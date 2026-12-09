import { computed } from 'vue';
import { createDiscreteApi, darkTheme } from 'naive-ui';
import { useDesignSettingWithOut } from '@/store/modules/designSetting';
import { lighten } from '@/utils';

/**
 * 挂载 Naive UI 脱离组件上下文的 API。
 * 供路由守卫、请求拦截器以及 setup 外逻辑统一使用。
 */
export function setupNaiveDiscreteApi() {
	const designStore = useDesignSettingWithOut();

	const configProviderPropsRef = computed(() => ({
		theme: designStore.darkTheme ? darkTheme : undefined,
		themeOverrides: {
			common: {
				primaryColor: designStore.appTheme,
				primaryColorHover: lighten(designStore.appTheme, 6),
				primaryColorPressed: lighten(designStore.appTheme, 6),
			},
			LoadingBar: {
				colorLoading: designStore.appTheme,
			},
		},
	}));

	const { message, dialog, notification, loadingBar } = createDiscreteApi(
		['message', 'dialog', 'notification', 'loadingBar'],
		{
			configProviderProps: configProviderPropsRef,
		}
	);

	window['$message'] = message;
	window['$dialog'] = dialog;
	window['$notification'] = notification;
	window['$loading'] = loadingBar;
}
