<script setup lang="ts">
import { computed, h, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDialog, useMessage } from 'naive-ui';
import { isValid, parseISO } from 'date-fns';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { DialogForm, type DialogFormRef } from '@/components/DialogForm';
import { RemoteSelect } from '@/components/RemoteSelect';
import { formatToDateTime } from '@/utils/dateUtil';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import {
	createEmployee,
	getEmployee,
	getEmployeePage,
	updateEmployee,
	updateEmployeeMembership,
	updateEmployeeStatus,
	type AdminEmployee,
} from '@/api/admin/employees';
import { getStorePage, type AdminStore } from '@/api/admin/stores';
import type { ITableActions } from '/#/utils';

const route = useRoute();
const router = useRouter();
const dialog = useDialog();
const message = useMessage();
const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);
const storeId = computed(() => {
	const value = route.query.store_id;
	if (value === undefined) return null;
	if (
		typeof value !== 'string' ||
		!/^[1-9]\d*$/.test(value) ||
		!Number.isSafeInteger(Number(value))
	)
		return NaN;
	return Number(value);
});
const storeName = computed(() =>
	typeof route.query.store_name === 'string' ? route.query.store_name : ''
);
const initialStoreOptions = computed(() =>
	storeId.value !== null && Number.isSafeInteger(storeId.value) && storeName.value
		? [{ id: storeId.value, name: storeName.value }]
		: []
);
const searchSchemas: FormSchema[] = [
	{
		field: 'keyword',
		label: '姓名',
		component: 'NInput',
		componentProps: { placeholder: '姓名或昵称', clearable: true },
	},
	{
		field: 'store_id',
		label: '所属门店',
		component: RemoteSelect,
		defaultValue:
			storeId.value !== null && Number.isSafeInteger(storeId.value)
				? storeId.value
				: undefined,
		componentProps: {
			placeholder: '搜索并选择门店',
			labelField: 'name',
			valueField: 'id',
			searchField: 'keyword',
			loadOptionsApi: getStorePage,
			initialOptions: initialStoreOptions,
		},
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
	{
		field: 'role',
		label: '角色',
		component: 'NSelect',
		componentProps: {
			clearable: true,
			options: [
				{ label: '店长', value: 'store_manager' },
				{ label: '员工', value: 'employee' },
			],
		},
	},
];
const createSchemas: FormSchema[] = [
	{
		field: 'mobile',
		label: '手机号',
		component: 'NInput',
		componentProps: { maxlength: 20, placeholder: '请输入员工手机号' },
		rules: [
			{ required: true, message: '请输入员工手机号', trigger: ['input', 'blur'] },
			{
				validator: (_rule: unknown, value: string) => /^\+?[0-9]{7,20}$/.test(value ?? ''),
				message: '请输入有效的手机号',
				trigger: ['input', 'blur'],
			},
		],
	},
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
	{
		field: 'role',
		label: '角色',
		component: 'NSelect',
		componentProps: {
			options: [
				{ label: '员工', value: 'employee' },
				{ label: '店长', value: 'store_manager' },
			],
		},
		rules: [{ required: true, message: '请选择角色', trigger: ['change'] }],
	},
];
const [registerSearch, { getFieldsValue, setFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 100,
});

function formatCreatedAt(value: string): string {
	const date = parseISO(value);
	return isValid(date) ? formatToDateTime(date, 'yyyy-MM-dd HH:mm:ss') : '—';
}

interface EmployeeCreateValues {
	mobile: string;
	name?: string | null;
	nickname?: string | null;
}
interface EmployeeEditValues {
	name?: string | null;
	nickname?: string | null;
	role: 'store_manager' | 'employee';
}

function openCreate() {
	formRef.value?.openModal({
		title: '新增员工',
		formConfig: () => ({ schemas: createSchemas, labelWidth: 100, gridProps: { cols: 1 } }),
		submitApi: (values: EmployeeCreateValues) =>
			createEmployee({
				mobile: values.mobile.trim(),
				name: values.name?.trim() || null,
				nickname: values.nickname?.trim() || null,
			}),
	});
}

function openEdit(row: AdminEmployee) {
	formRef.value?.openModal({
		title: '编辑员工',
		param: { name: row.name ?? '', nickname: row.nickname ?? '', role: row.role },
		formConfig: () => ({ schemas: editSchemas, labelWidth: 100, gridProps: { cols: 1 } }),
		submitApi: (values: EmployeeEditValues) =>
			updateEmployee(row.id, {
				name: values.name?.trim() || null,
				nickname: values.nickname?.trim() || null,
				role: values.role,
			}),
	});
}

async function openMembership(row: AdminEmployee) {
	try {
		const [detail, page] = await Promise.all([
			getEmployee(row.id),
			getStorePage({ current_page: 1, per_page: 100 }),
		]);
		const membership = detail.stores.find((item) => item.status === 'active');
		const storeOptions = page.data
			.filter((store: AdminStore) => store.status === 'active')
			.map((store: AdminStore) => ({ label: store.name, value: store.id }));
		const membershipSchemas: FormSchema[] = [
			{
				field: 'store_id',
				label: '门店',
				component: 'NSelect',
				componentProps: {
					clearable: true,
					options: storeOptions,
					placeholder: '不分配门店',
				},
			},
			{
				field: 'name',
				label: '成员名称',
				component: 'NInput',
				componentProps: { maxlength: 100, placeholder: '请输入成员名称' },
				rules: [{ required: true, message: '请输入成员名称', trigger: ['input', 'blur'] }],
			},
		];
		formRef.value?.openModal({
			title: '调整门店成员关系',
			param: {
				store_id: membership?.store_id ?? null,
				name: membership?.name || row.name || row.nickname || '',
			},
			formConfig: () => ({
				schemas: membershipSchemas,
				labelWidth: 100,
				gridProps: { cols: 1 },
			}),
			submitApi: (values: { store_id: number | null; name: string }) => {
				if (values.store_id === null) {
					return updateEmployeeMembership(row.id, {
						store_id: null,
						name: values.name.trim(),
					});
				}
				return updateEmployeeMembership(row.id, {
					store_id: values.store_id,
					name: values.name.trim(),
				});
			},
		});
	} catch {
		message.error('门店成员资料加载失败');
	}
}

function confirmStatus(row: AdminEmployee) {
	const status = row.status === 'active' ? 'disabled' : 'active';
	dialog.warning({
		title: status === 'disabled' ? '禁用员工' : '启用员工',
		content:
			status === 'disabled'
				? `确认禁用“${row.name || row.nickname || `员工 ${row.id}`}”吗？禁用后该账号令牌将失效。`
				: `确认启用“${row.name || row.nickname || `员工 ${row.id}`}”吗？`,
		positiveText: '确认',
		negativeText: '取消',
		onPositiveClick: async () => {
			await updateEmployeeStatus(row.id, status);
			message.success(status === 'disabled' ? '员工已禁用' : '员工已启用');
			table.reloadTable();
		},
	});
}
const columns: BasicColumn<AdminEmployee>[] = [
	{ title: '员工 ID', key: 'id', width: 100 },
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
		title: '角色',
		key: 'role',
		width: 120,
		render: (row) => (row.role === 'store_manager' ? '店长' : '员工'),
	},
	{
		title: '状态',
		key: 'status',
		width: 120,
		render: (row) => (row.status === 'active' ? '启用' : '禁用'),
	},
	{ title: '所属门店', key: 'store', width: 200, render: (row) => row.store?.name ?? '未分配' },
];
const actionColumn: BasicColumn<AdminEmployee> = {
	title: '操作',
	key: 'action',
	width: 280,
	fixed: 'right',
	render: (row) =>
		h(TableAction, {
			style: 'text',
			actions: [
				{ label: '编辑资料', onClick: () => openEdit(row) },
				{ label: '调整门店', onClick: () => void openMembership(row) },
				{
					label: row.status === 'active' ? '禁用' : '启用',
					onClick: () => confirmStatus(row),
				},
			],
		}),
};
const table: ITableActions<AdminEmployee> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		if (Number.isNaN(storeId.value)) throw new Error('门店 ID 无效');
		return getEmployeePage({ ...getFieldsValue(), ...page });
	},
};
const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + Number(column.width || 0), 0) +
		Number(actionColumn.width)
);
watch(
	() => [route.query.store_id, route.query.store_name],
	async () => {
		await setFieldsValue({
			store_id:
				storeId.value !== null && Number.isSafeInteger(storeId.value)
					? storeId.value
					: null,
		});
		table.reloadTable();
	}
);
</script>

<template>
	<n-card title="员工管理" :bordered="false">
		<n-alert v-if="Number.isNaN(storeId)" type="info" class="mb-4">
			门店 ID 无效
			<n-button
				text
				type="primary"
				class="ml-3"
				@click="router.replace({ name: 'employees_index' })"
			>
				查看全部员工
			</n-button>
		</n-alert>
		<BasicForm
			@register="registerSearch"
			@submit="table.reloadTable"
			@reset="table.reloadTable"
		/>
		<n-alert v-if="listError" type="error" :title="listError" class="my-3" />
		<BasicTable
			class="mt-4"
			ref="tableRef"
			:columns="table.columns"
			:action-column="table.actionColumn"
			:request="table.loadDataTable"
			:scroll-x="scrollX"
			:row-key="rowKey"
			@fetch-error="listError = '员工列表加载失败，请检查筛选条件或稍后重试。'"
		>
			<template #toolbar>
				<n-button type="primary" @click="openCreate">新增员工</n-button>
			</template>
		</BasicTable>
		<DialogForm ref="formRef" @success="table.reloadTable" />
	</n-card>
</template>
