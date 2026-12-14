import type { RouteRecordRaw } from 'vue-router';
import { Layout } from '@/router/constant';
import { FileTextOutlined } from '@vicons/antd';
import { renderIcon } from '@/utils/icon';

const routeName = 'ai-operations';

const routes: Array<RouteRecordRaw> = [
	{
		path: `/${routeName}`,
		name: routeName,
		component: Layout,
		meta: {
			title: '任务记录',
			icon: renderIcon(FileTextOutlined),
			sort: 50,
		},
		children: [
			{
				path: 'tasks',
				name: `${routeName}_tasks`,
				meta: {
					title: '任务记录',
				},
				component: () => import('@/views/operations/ai-tasks/index.vue'),
			},
		],
	},
];

export default routes;
