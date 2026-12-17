import { RouteRecordRaw } from 'vue-router';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';
import { DashboardOutlined } from '@vicons/antd';

const sort = 0;
const routeName = 'dashboard';
const routePath = `/${routeName}`;

const routes: Array<RouteRecordRaw> = [
	{
		path: routePath,
		name: routeName,
		component: Layout,
		redirect: '/dashboard/index',
		meta: {
			title: '主控台',
			icon: renderIcon(DashboardOutlined),
			sort,
		},
		children: [
			{
				path: 'index',
				name: `${routeName}_index`,
				meta: {
					title: '工作台',
					keepAlive: true,
				},
				component: () => import('@/views/dashboard/index.vue'),
			},
		],
	},
];

export default routes;
