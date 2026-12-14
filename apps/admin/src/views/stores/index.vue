<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { isValid, parseISO } from 'date-fns';
import { useRouter } from 'vue-router';
import { useDialog, useMessage } from 'naive-ui';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { DialogForm, type DialogFormRef } from '@/components/DialogForm';
import { formatToDateTime } from '@/utils/dateUtil';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import {
	createStore,
	getStorePage,
	updateStore,
	updateStoreStatus,
	type AdminStore,
} from '@/api/admin/stores';
import type { ITableActions } from '/#/utils';

const router = useRouter();
const dialog = useDialog();
const message = useMessage();
const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);
interface StoreFormValues {
	name: string;
	manager_name: string;
	manager_mobile: string;
}

const searchSchemas: FormSchema[] = [
	{
		field: 'keyword',
		label: '门店名称',
		component: 'NInput',
		componentProps: { placeholder: '请输入门店名称', clearable: true },
	},
];
const editSchemas: FormSchema[] = [
	{
		field: 'name',
		label: '门店名称',
		component: 'NInput',
		componentProps: { maxlength: 200, placeholder: '请输入门店名称' },
		rules: [
			{ required: true, message: '请输入门店名称', trigger: ['input', 'blur'] },
			{
				validator: (_rule: unknown, value: string) => Boolean(value?.trim()),
				message: '门店名称不能为空',
				trigger: ['input', 'blur'],
			},
		],
	},
	{
		field: 'manager_name',
		label: '店长姓名',
		component: 'NInput',
		componentProps: { maxlength: 100, placeholder: '请输入店长姓名' },
	},
	{
		field: 'manager_mobile',
		label: '店长手机号',
		component: 'NInput',
		componentProps: { maxlength: 20, placeholder: '请输入店长手机号' },
	},
];
const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 100,
});

function openForm(row?: AdminStore) {
	formRef.value?.openModal({
		title: row ? '修改门店' : '新增门店',
		param: row
			? {
					name: row.name,
					manager_name: row.manager?.name ?? '',
					manager_mobile: row.manager?.mobile ?? '',
				}
			: undefined,
		formConfig: () => ({ schemas: editSchemas, labelWidth: 100, gridProps: { cols: 2 } }),
		submitApi: (values: StoreFormValues) => {
			const managerName = values.manager_name.trim();
			const managerMobile = values.manager_mobile.trim();
			if (Boolean(managerName) !== Boolean(managerMobile)) {
				message.error('店长姓名和手机号需同时填写');
				return null;
			}
			const data = {
				name: values.name.trim(),
				manager_name: managerName || null,
				manager_mobile: managerMobile || null,
			};
			return row ? updateStore(row.id, data) : createStore(data);
		},
	});
}

function managerName(row: AdminStore): string {
	return row.manager?.name ?? (row.manager ? '未填写' : '未设置');
}

function managerMobile(row: AdminStore): string {
	return row.manager?.mobile ?? (row.manager ? '未填写' : '未设置');
}

function formatCreatedAt(value: string): string {
	const date = parseISO(value);
	return isValid(date) ? formatToDateTime(date, 'yyyy-MM-dd HH:mm:ss') : '—';
}

function confirmStatus(row: AdminStore) {
	const status = row.status === 'active' ? 'disabled' : 'active';
	dialog.warning({
		title: status === 'disabled' ? '禁用门店' : '启用门店',
		content:
			status === 'disabled'
				? `禁用“${row.name}”后，店长和员工将无法访问门店业务，包括付费功能。确认禁用吗？`
				: `确认启用“${row.name}”吗？`,
		positiveText: '确认',
		negativeText: '取消',
		onPositiveClick: async () => {
			await updateStoreStatus(row.id, status);
			message.success(status === 'disabled' ? '门店已禁用' : '门店已启用');
			table.reloadTable();
		},
	});
}

const columns: BasicColumn<AdminStore>[] = [
	{ title: '门店 ID', key: 'id', width: 100 },
	{ title: '门店名称', key: 'name', width: 220 },
	{
		title: '状态',
		key: 'status',
		width: 100,
		render: (row) => (row.status === 'active' ? '启用' : '禁用'),
	},
	{
		title: '订阅套餐',
		key: 'subscription',
		width: 160,
		render: (row) => row.subscription?.plan || '未订阅',
	},
	{
		title: '到期时间',
		key: 'subscription_expires_at',
		width: 190,
		render: (row) =>
			row.subscription ? formatCreatedAt(row.subscription.expires_at) : '—',
	},
	{ title: '店长姓名', key: 'manager_name', width: 140, render: managerName },
	{
		title: '店长电话',
		key: 'manager_mobile',
		width: 150,
		render: managerMobile,
	},
	{ title: '有效员工', key: 'active_members_count', width: 110 },
	{
		title: '创建时间',
		key: 'created_at',
		width: 190,
		render: (row) => formatCreatedAt(row.created_at),
	},
];
const actionColumn: BasicColumn<AdminStore> = {
	title: '操作',
	key: 'action',
	width: 230,
	fixed: 'right',
	render: (row) =>
		h(TableAction, {
			style: 'text',
			actions: [
				{ label: '编辑', onClick: () => openForm(row) },
				{
					label: row.status === 'active' ? '禁用' : '启用',
					onClick: () => confirmStatus(row),
				},
				{
					label: '查看员工',
					onClick: () =>
						void router.push({
							name: 'employees_index',
							query: { store_id: String(row.id), store_name: row.name },
						}),
				},
			],
		}),
};
const table: ITableActions<AdminStore> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const keyword = String(getFieldsValue()?.keyword ?? '').trim();
		return getStorePage({ ...(keyword ? { keyword } : {}), ...page });
	},
};
const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + Number(column.width || 0), 0) +
		Number(actionColumn.width)
);
</script>

<template>
	<n-card title="门店管理" :bordered="false">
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
			@fetch-error="listError = '门店列表加载失败，请稍后重试。'"
		>
			<template #toolbar>
				<n-button type="primary" @click="openForm()">新增门店</n-button>
			</template>
		</BasicTable>
		<DialogForm ref="formRef" @success="table.reloadTable" />
	</n-card>
</template>
