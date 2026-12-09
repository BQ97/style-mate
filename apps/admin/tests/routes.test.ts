import { describe, expect, it } from 'vite-plus/test';
import type { RouteRecordRaw } from 'vue-router';
import dashboardRoutes from '../src/router/modules/0-dashboard';
import systemRoutes from '../src/router/modules/100-system';

const routes = [...dashboardRoutes, ...systemRoutes] as RouteRecordRaw[];

function flattenRoutes(items: RouteRecordRaw[]): RouteRecordRaw[] {
	return items.flatMap((item) => [item, ...flattenRoutes(item.children ?? [])]);
}

describe('static route configuration', () => {
	const flattened = flattenRoutes(routes);

	it('contains the dashboard and system modules', () => {
		expect(routes.map((route) => route.name)).toEqual(
			expect.arrayContaining(['dashboard', 'system'])
		);
	});

	it('uses unique route names', () => {
		const names = flattened.map((route) => route.name).filter(Boolean);
		expect(new Set(names).size).toBe(names.length);
	});

	it('uses unique paths', () => {
		const paths = flattened.map((route) => route.path);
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
