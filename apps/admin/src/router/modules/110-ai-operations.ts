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
				path: 'recognition',
				name: `${routeName}_recognition`,
				meta: {
					title: '衣物识别',
					category: 'recognition',
				},
				component: () => import('@/views/operations/ai-tasks/index.vue'),
			},
			{
				path: 'outfit',
				name: `${routeName}_outfit`,
				meta: {
					title: '穿搭生成',
					category: 'outfit',
				},
				component: () => import('@/views/operations/ai-tasks/index.vue'),
			},
			{
				path: 'subject-analysis',
				name: `${routeName}_subject_analysis`,
				meta: {
					title: '主体分析',
					category: 'subject_analysis',
				},
				component: () => import('@/views/operations/ai-tasks/index.vue'),
			},
			{
				path: 'try-on',
				name: `${routeName}_try_on`,
				meta: {
					title: '虚拟试穿',
					category: 'try_on',
				},
				component: () => import('@/views/operations/ai-tasks/index.vue'),
			},
		],
	},
];

export default routes;
