import type { RouteRecordRaw } from 'vue-router';
import { SafetyOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/administrators',
		name: 'administrators',
		component: Layout,
		redirect: '/administrators/index',
		meta: { title: '管理员管理', icon: renderIcon(SafetyOutlined), sort: 35 },
		children: [
			{
				path: 'index',
				name: 'administrators_index',
				component: () => import('@/views/administrators/index.vue'),
				meta: {
					title: '管理员管理',
					description: '查看和管理后台管理员账号。',
				},
			},
		],
	},
];

export default routes;
