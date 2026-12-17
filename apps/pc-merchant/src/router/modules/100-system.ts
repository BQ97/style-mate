import { RouteRecordRaw } from 'vue-router';
import { Layout } from '@/router/constant';
import { WalletOutlined } from '@vicons/antd';
import { renderIcon } from '@/utils/icon';

const sort = 100;
const routeName = 'system';
const routePath = `/${routeName}`;

const routes: Array<RouteRecordRaw> = [
	{
		path: routePath,
		name: routeName,
		component: Layout,
		meta: {
			title: '系统管理',
			icon: renderIcon(WalletOutlined),
			sort,
		},
		children: [
			{
				path: 'editor',
				name: `${routeName}_editor`,
				meta: {
					title: 'editor',
				},
				component: () => import('@/views/system/editor/index.vue'),
			},
		],
	},
];

export default routes;
