<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import type { ITableActions } from '/#/utils';

interface AdministratorRow {
	id: number;
	name: string | null;
	email: string;
	role: string;
	status: 'active' | 'disabled';
	last_login_at: string | null;
}

const tableRef = shallowRef<TableActionType | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);

const searchSchemas: FormSchema[] = [
	{
		field: 'keyword',
		label: '管理员',
		component: 'NInput',
		componentProps: {
			disabled: true,
			placeholder: '搜索姓名或邮箱',
			clearable: true,
		},
	},
	{
		field: 'status',
		label: '账号状态',
		component: 'NSelect',
		componentProps: {
			disabled: true,
			clearable: true,
			placeholder: '全部状态',
			options: [
				{ label: '启用', value: 'active' },
				{ label: '禁用', value: 'disabled' },
			],
		},
	},
];

const [registerSearch] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 100,
	submitButtonOptions: { disabled: true },
	resetButtonOptions: { disabled: true },
});

const columns: BasicColumn<AdministratorRow>[] = [
	{ title: '管理员 ID', key: 'id', width: 110 },
	{ title: '姓名', key: 'name', width: 180, render: (row) => row.name || '未填写' },
	{ title: '邮箱', key: 'email', width: 220 },
	{ title: '角色', key: 'role', width: 140 },
	{
		title: '状态',
		key: 'status',
		width: 110,
		render: (row) => (row.status === 'active' ? '启用' : '禁用'),
	},
	{
		title: '最近登录',
		key: 'last_login_at',
		width: 190,
		render: (row) => row.last_login_at || '从未登录',
	},
];

const actionColumn: BasicColumn<AdministratorRow> = {
	title: '操作',
	key: 'action',
	width: 160,
	fixed: 'right',
	render: () =>
		h(TableAction, {
			style: 'text',
			actions: [
				{ label: '编辑', disabled: true },
				{ label: '启用/禁用', disabled: true },
			],
		}),
};

const table: ITableActions<AdministratorRow> = {
	columns,
	actionColumn,
	reloadTable: () => {
		listError.value = '';
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable() {
		throw new Error('管理员账号管理接口尚未提供');
	},
};

const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + Number(column.width || 0), 0) +
		Number(actionColumn.width)
);
</script>

<template>
	<n-card title="管理员管理" :bordered="false">
		<n-alert type="info" :bordered="false" class="mb-4">
			服务端尚未提供管理员账号管理接口；列表、新增、编辑和启停功能将在接口支持后接入。
		</n-alert>

		<BasicForm
			@register="registerSearch"
			@submit="table.reloadTable"
			@reset="table.reloadTable"
		/>
		<n-alert v-if="listError" type="error" :title="listError" class="my-3" />

		<BasicTable
			ref="tableRef"
			:columns="table.columns"
			:action-column="table.actionColumn"
			:request="table.loadDataTable"
			:scroll-x="scrollX"
			:row-key="rowKey"
			:immediate="false"
			@fetch-error="listError = '管理员列表暂不可用，请等待服务端接口支持。'"
		>
			<template #toolbar>
				<n-button type="primary" disabled>新增管理员</n-button>
			</template>
		</BasicTable>
	</n-card>
</template>
