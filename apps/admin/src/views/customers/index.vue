<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { useDialog, useMessage } from 'naive-ui';
import { isValid, parseISO } from 'date-fns';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { DialogForm, type DialogFormRef } from '@/components/DialogForm';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import { formatToDateTime } from '@/utils/dateUtil';
import {
	getCustomer,
	getCustomerPage,
	updateCustomer,
	updateCustomerStatus,
	type AdminCustomer,
} from '@/api/admin/customers';
import type { ITableActions } from '/#/utils';

const dialog = useDialog();
const message = useMessage();
const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);

const searchSchemas: FormSchema[] = [
	{
		field: 'keyword',
		label: '姓名',
		component: 'NInput',
		componentProps: { placeholder: '姓名或昵称', clearable: true },
	},
	{
		field: 'status',
		label: '账号状态',
		component: 'NSelect',
		componentProps: {
			clearable: true,
			options: [
				{ label: '启用', value: 'active' },
				{ label: '禁用', value: 'disabled' },
			],
		},
	},
];
const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 100,
});

const editSchemas: FormSchema[] = [
	{
		field: 'name',
		label: '姓名',
		component: 'NInput',
		componentProps: { maxlength: 100, placeholder: '请输入姓名' },
	},
	{
		field: 'nickname',
		label: '昵称',
		component: 'NInput',
		componentProps: { maxlength: 100, placeholder: '请输入昵称' },
	},
];

function formatCreatedAt(value: string): string {
	const date = parseISO(value);
	return isValid(date) ? formatToDateTime(date, 'yyyy-MM-dd HH:mm:ss') : '—';
}

function openEdit(row: AdminCustomer) {
	formRef.value?.openModal({
		title: '编辑客户资料',
		param: { name: row.name ?? '', nickname: row.nickname ?? '' },
		formConfig: () => ({ schemas: editSchemas, labelWidth: 100, gridProps: { cols: 1 } }),
		submitApi: (values: { name?: string | null; nickname?: string | null }) =>
			updateCustomer(row.id, {
				name: values.name?.trim() || null,
				nickname: values.nickname?.trim() || null,
			}),
	});
}

async function openDetail(row: AdminCustomer) {
	try {
		const detail = await getCustomer(row.id);
		const customer = detail.customer;
		dialog.info({
			title: '客户详情',
			content: () =>
				h('div', { class: 'space-y-2' }, [
					h('div', `客户 ID：${customer.id}`),
					h('div', `姓名：${customer.name || '未填写'}`),
					h('div', `昵称：${customer.nickname || '未填写'}`),
					h('div', `账号状态：${customer.status === 'active' ? '启用' : '禁用'}`),
					h('div', `创建时间：${formatCreatedAt(customer.created_at)}`),
				]),
			positiveText: '关闭',
		});
	} catch {
		message.error('客户详情加载失败');
	}
}

function confirmStatus(row: AdminCustomer) {
	const status = row.status === 'active' ? 'disabled' : 'active';
	dialog.warning({
		title: status === 'disabled' ? '禁用客户' : '启用客户',
		content: status === 'disabled'
			? `确认禁用“${row.name || row.nickname || `客户 ${row.id}`}”吗？禁用后该账号令牌将失效。`
			: `确认启用“${row.name || row.nickname || `客户 ${row.id}`}”吗？`,
		positiveText: '确认',
		negativeText: '取消',
		onPositiveClick: async () => {
			await updateCustomerStatus(row.id, status);
			message.success(status === 'disabled' ? '客户已禁用' : '客户已启用');
			table.reloadTable();
		},
	});
}

const columns: BasicColumn<AdminCustomer>[] = [
	{ title: '客户 ID', key: 'id', width: 100 },
	{ title: '姓名', key: 'name', width: 160, render: (row) => row.name || '未填写' },
	{ title: '昵称', key: 'nickname', width: 160, render: (row) => row.nickname || '未填写' },
	{ title: '手机号', key: 'mobile', width: 150 },
	{
		title: '最后登录时间',
		key: 'last_login_at',
		width: 190,
		render: (row) => (row.last_login_at ? formatCreatedAt(row.last_login_at) : '从未登录'),
	},
	{
		title: '状态',
		key: 'status',
		width: 120,
		render: (row) => (row.status === 'active' ? '启用' : '禁用'),
	},
	{
		title: '创建时间',
		key: 'created_at',
		width: 190,
		render: (row) => formatCreatedAt(row.created_at),
	},
];
const actionColumn: BasicColumn<AdminCustomer> = {
	title: '操作',
	key: 'action',
	width: 220,
	fixed: 'right',
	render: (row) =>
		h(TableAction, {
			style: 'text',
			actions: [
				{ label: '查看详情', onClick: () => void openDetail(row) },
				{ label: '编辑资料', onClick: () => openEdit(row) },
				{
					label: row.status === 'active' ? '禁用' : '启用',
					onClick: () => confirmStatus(row),
				},
			],
		}),
};
const table: ITableActions<AdminCustomer> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const fields = getFieldsValue() ?? {};
		const keyword = String(fields.keyword ?? '').trim();
		return getCustomerPage({
			...(keyword ? { keyword } : {}),
			...(fields.status ? { status: fields.status } : {}),
			...page,
		});
	},
};
const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + Number(column.width || 0), 0) +
		Number(actionColumn.width)
);
</script>

<template>
	<n-card title="客户管理" :bordered="false">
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
			@fetch-error="listError = '客户列表加载失败，请检查筛选条件或稍后重试。'"
		/>
		<DialogForm ref="formRef" @success="table.reloadTable" />
	</n-card>
</template>
