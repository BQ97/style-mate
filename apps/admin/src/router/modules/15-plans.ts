import type { RouteRecordRaw } from 'vue-router';
import { AppstoreOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/plans',
		name: 'plans',
		component: Layout,
		redirect: '/plans/index',
		meta: { title: '套餐管理', icon: renderIcon(AppstoreOutlined), sort: 15 },
		children: [
			{
				path: 'index',
				name: 'plans_index',
				component: () => import('@/views/plans/index.vue'),
				meta: { title: '套餐管理' },
			},
		],
	},
];

export default routes;
