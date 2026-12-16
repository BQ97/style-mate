import type { RouteRecordRaw } from 'vue-router';
import { TagsOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/garment-taxonomy',
		name: 'garment-taxonomy',
		component: Layout,
		redirect: '/garment-taxonomy/index',
		meta: { title: '分类标签', icon: renderIcon(TagsOutlined), sort: 45 },
		children: [
			{
				path: 'index',
				name: 'garment-taxonomy_index',
				component: () => import('@/views/garment-taxonomy/index.vue'),
				meta: {
					title: '分类标签',
					description: '维护衣物识别和衣橱使用的分类与标签规则。',
				},
			},
		],
	},
];

export default routes;
