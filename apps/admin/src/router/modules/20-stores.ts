import type { RouteRecordRaw } from 'vue-router';
import { ShopOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/stores',
		name: 'stores',
		component: Layout,
		redirect: '/stores/index',
		meta: { title: '门店管理', icon: renderIcon(ShopOutlined), sort: 20 },
		children: [
			{
				path: 'index',
				name: 'stores_index',
				component: () => import('@/views/stores/index.vue'),
				meta: {
					title: '门店管理',
					description: '维护门店并查看所属员工。',
				},
			},
			{
				path: ':id',
				name: 'stores_detail',
				component: () => import('@/views/placeholder/index.vue'),
				meta: {
					title: '门店详情',
					description: '查看门店资料和所属员工列表。',
					hidden: true,
					activeMenu: 'stores_index',
				},
			},
		],
	},
];

export default routes;
