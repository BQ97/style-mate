import type { Component as VueComponent } from 'vue';
import type { RouteRecordRaw, RouteMeta } from 'vue-router';

export type RouteComponent = VueComponent | (() => Promise<unknown>);

export interface AppRouteRecordRaw
	extends Omit<RouteRecordRaw, 'meta' | 'children' | 'component' | 'components'> {
	name: string;
	meta: RouteMeta;
	component?: RouteComponent | string;
	components?: Record<string, RouteComponent>;
	children?: AppRouteRecordRaw[];
	props?: Recordable;
	fullPath?: string;
}

export interface Meta {
	// 名称
	title: string;
	// 是否忽略权限
	ignoreAuth?: boolean;
	permissions?: string[];
	// 是否不缓存
	noKeepAlive?: boolean;
	// 是否固定在tab上
	affix?: boolean;
	// tab上的图标
	icon?: string;
	// 跳转地址
	frameSrc?: string;
	// 外链跳转地址
	externalLink?: string;
	//隐藏
	hidden?: boolean;
}

export interface Menu {
	title: string;
	label: string;
	key: string;
	meta: RouteMeta;
	name: string;
	component?: RouteComponent | string;
	components?: Record<string, RouteComponent>;
	children?: AppRouteRecordRaw[];
	props?: Recordable;
	fullPath?: string;
	icon?: unknown;
	path: string;
	permissions?: string[];
	redirect?: string;
	sort?: number;
}

export interface IModuleType {
	default: Array<RouteRecordRaw> | RouteRecordRaw;
}
