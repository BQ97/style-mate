import { describe, expect, it, vi } from 'vite-plus/test';
import { createMemoryHistory, createRouter, type RouteRecordRaw } from 'vue-router';
import dashboardRoutes from '../src/router/modules/0-dashboard';
import orderRoutes from '../src/router/modules/10-orders';
import planRoutes from '../src/router/modules/15-plans';
import storeRoutes from '../src/router/modules/20-stores';
import employeeRoutes from '../src/router/modules/30-employees';
import administratorRoutes from '../src/router/modules/35-administrators';
import customerRoutes from '../src/router/modules/40-customers';
import garmentTaxonomyRoutes from '../src/router/modules/45-garment-taxonomy';
import systemRoutes from '../src/router/modules/100-system';
import aiRoutes from '../src/router/modules/110-ai-operations';
import { generatorMenu } from '../src/utils';

vi.mock('@/api/system/upload', () => ({ uploadFile: vi.fn() }));

const routes = [
	...dashboardRoutes,
	...orderRoutes,
	...planRoutes,
	...storeRoutes,
	...employeeRoutes,
	...administratorRoutes,
	...customerRoutes,
	...garmentTaxonomyRoutes,
	...aiRoutes,
	...systemRoutes,
];

function flattenRoutes(items: RouteRecordRaw[]): RouteRecordRaw[] {
	return items.flatMap((item) => [item, ...flattenRoutes(item.children ?? [])]);
}

function fullPaths(items: RouteRecordRaw[], parent = ''): string[] {
	return items.flatMap((item) => {
		const path = item.path.startsWith('/') ? item.path : `${parent}/${item.path}`;
		return [path, ...fullPaths(item.children ?? [], path)];
	});
}

describe('static route configuration', () => {
	const flattened = flattenRoutes(routes);

	it('shows the requested menus in order without template menus', () => {
		expect(generatorMenu(routes).map((menu) => menu.label)).toEqual([
			'仪表盘',
			'订单管理',
			'套餐管理',
			'门店管理',
			'员工管理',
			'管理员管理',
			'客户管理',
			'分类标签',
			'任务记录',
		]);
	});

	it('resolves menu pages, store detail and the existing profile', () => {
		const router = createRouter({ history: createMemoryHistory(), routes });
		for (const [path, name] of [
			['/dashboard/index', 'dashboard_index'],
			['/orders/index', 'orders_index'],
			['/plans/index', 'plans_index'],
			['/stores/index', 'stores_index'],
			['/employees/index', 'employees_index'],
			['/administrators/index', 'administrators_index'],
			['/customers/index', 'customers_index'],
			['/garment-taxonomy/index', 'garment-taxonomy_index'],
			['/ai-operations/recognition', 'ai-operations_recognition'],
			['/ai-operations/outfit', 'ai-operations_outfit'],
			['/ai-operations/try-on', 'ai-operations_try_on'],
			['/ai-operations/subject-analysis', 'ai-operations_subject_analysis'],
			['/stores/123', 'stores_detail'],
			['/system/profile', 'system_profile'],
		]) {
			expect(router.resolve(path).name).toBe(name);
		}
		expect(router.resolve('/stores/123').meta.activeMenu).toBe('stores_index');
		expect(router.resolve('/stores/123').params.id).toBe('123');
	});

	it('uses unique route names', () => {
		const names = flattened.map((route) => route.name).filter(Boolean);
		expect(new Set(names).size).toBe(names.length);
	});

	it('uses unique paths', () => {
		const paths = fullPaths(routes);
		expect(new Set(paths).size).toBe(paths.length);
	});

	it('provides a component, redirect, or children for every route', () => {
		for (const route of flattened) {
			expect(Boolean(route.component || route.redirect || route.children?.length)).toBe(true);
		}
	});

	it('provides a title for every route', () => {
		for (const route of flattened) {
			expect(typeof route.meta?.title).toBe('string');
			expect(String(route.meta?.title).trim()).not.toBe('');
		}
	});
});
