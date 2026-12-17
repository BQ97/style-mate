import 'vue-router';

declare module '*.vue' {
	import { DefineComponent } from 'vue';
	const Component: DefineComponent<Record<string, never>, Record<string, never>, unknown>;
	export default Component;
}

declare module 'virtual:*' {
	const result: any;
	export default result;
}

declare module 'vue-router' {
	interface RouteMeta {
		keepAlive?: boolean;
		title: string;
		// 是否忽略权限
		ignoreAuth?: boolean;
		permissions?: string[];
		// 是否不缓存
		noKeepAlive?: boolean;
		// 是否固定在tab上
		affix?: boolean;
		// tab上的图标
		icon?: string | (() => VNode);
		// 跳转地址
		frameSrc?: string;
		// 外链跳转地址
		externalLink?: string;
		//隐藏
		hidden?: boolean;
		alwaysShow?: boolean;
		sort?: number;
	}
}
