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
				component: () => import('@/views/placeholder/index.vue'),
				meta: {
					title: '套餐管理',
					description: '维护门店订阅套餐目录。',
				},
			},
		],
	},
];

export default routes;
