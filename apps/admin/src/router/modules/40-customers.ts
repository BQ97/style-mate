import type { RouteRecordRaw } from 'vue-router';
import { UserOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/customers',
		name: 'customers',
		component: Layout,
		redirect: '/customers/index',
		meta: { title: '客户管理', icon: renderIcon(UserOutlined), sort: 40 },
		children: [
			{
				path: 'index',
				name: 'customers_index',
				component: () => import('@/views/customers/index.vue'),
				meta: {
					title: '客户管理',
					description: '查看和管理客户账号及其资料。',
				},
			},
		],
	},
];

export default routes;
