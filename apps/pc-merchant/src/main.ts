import './styles/tailwind.css';
import { createApp } from 'vue';
import App from './App.vue';
import router, { setupRouter } from './router';
import { setupStore } from '@/store';
import {
	setupNaiveDiscreteApi,
	setupDirectives,
	setupCustomComponents,
	setupErrorHandler,
} from '@/plugins';
import { AppProvider } from '@/components/Application';

async function bootstrap() {
	const appProvider = createApp(AppProvider);

	const app = createApp(App);

	setupErrorHandler(app);

	// 注册全局自定义组件
	setupCustomComponents(app);

	// 注册全局自定义指令，如：v-permission权限指令
	setupDirectives(app);

	// 挂载状态管理
	setupStore(app);

	// 挂载 Naive UI 脱离上下文的 API，供路由守卫和请求层使用
	setupNaiveDiscreteApi();

	// Provider 仍需挂载，保证组件内使用 useMessage、useDialog 等 API
	appProvider.mount('#appProvider', true);

	try {
		// 挂载路由 - 添加错误捕获
		setupRouter(app);

		// 路由准备就绪后挂载APP实例
		await router.isReady();

		const meta = document.createElement('meta');
		meta.name = 'naive-ui-style';
		document.head.appendChild(meta);

		app.mount('#app', true);
	} catch {
		void router.replace('/dashboard');
		app.mount('#app', true);
	}
}

void bootstrap();
