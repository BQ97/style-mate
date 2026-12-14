import type { RouteRecordRaw } from 'vue-router';
import { OrderedListOutlined } from '@vicons/antd';
import { Layout } from '@/router/constant';
import { renderIcon } from '@/utils/icon';

const routes: RouteRecordRaw[] = [
	{
		path: '/orders',
		name: 'orders',
		component: Layout,
		redirect: '/orders/index',
		meta: { title: '订单管理', icon: renderIcon(OrderedListOutlined), sort: 10 },
		children: [
			{
				path: 'index',
				name: 'orders_index',
				component: () => import('@/views/placeholder/index.vue'),
				meta: {
					title: '订单管理',
					description: '查看门店订阅套餐的订单与付款记录。',
				},
			},
		],
	},
];

export default routes;
