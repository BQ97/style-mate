import type { RouteRecordRaw } from 'vue-router';
import { TeamOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/employees',
		name: 'employees',
		component: Layout,
		redirect: '/employees/index',
		meta: { title: '员工管理', icon: renderIcon(TeamOutlined), sort: 30 },
		children: [
			{
				path: 'index',
				name: 'employees_index',
				component: () => import('@/views/employees/index.vue'),
				meta: {
					title: '员工管理',
					description: '查看和管理员工账号及其资料。',
				},
			},
		],
	},
];

export default routes;
