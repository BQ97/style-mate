<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { RemoteSelect } from '@/components/RemoteSelect';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import { getPaymentOrderPage, type AdminPaymentOrder } from '@/api/admin/orders';
import { getStorePage } from '@/api/admin/stores';
import { formatNullableDateTime } from '@/utils/dateUtil';
import type { ITableActions } from '/#/utils';

const tableRef = shallowRef<TableActionType | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);

const searchSchemas: FormSchema[] = [
	{
		field: 'order_id',
		label: '订单编号',
		component: 'NInput',
		componentProps: { placeholder: '请输入订单编号', clearable: true },
	},
	{
		field: 'store_id',
		label: '门店',
		component: RemoteSelect,
		componentProps: {
			placeholder: '搜索并选择门店',
			labelField: 'name',
			valueField: 'id',
			searchField: 'keyword',
			loadOptionsApi: getStorePage,
		},
	},
	{
		field: 'status',
		label: '订单状态',
		component: 'NSelect',
		componentProps: {
			placeholder: '全部状态',
			clearable: true,
			options: [
				{ label: '待支付', value: 'pending' },
				{ label: '已支付', value: 'paid' },
				{ label: '支付失败', value: 'failed' },
			],
		},
	},
];

const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 90,
});

const columns: BasicColumn<AdminPaymentOrder>[] = [
	{ title: '订单编号', key: 'id', width: 110 },
	{
		title: '套餐',
		key: 'plan',
		width: 180,
		render: (row) => row.snapshot.name || row.snapshot.code || '—',
	},
	{
		title: '门店',
		key: 'store',
		width: 200,
		render: (row) => `${row.store.name}（${row.store.id}）`,
	},
	{
		title: '下单员工',
		key: 'created_by_employee',
		width: 150,
		render: (row) => row.created_by_employee.nickname || row.created_by_employee.name || '—',
	},
	{
		title: '金额',
		key: 'amount',
		width: 120,
		render: (row) => `${row.currency} ${row.amount}`,
	},
	{
		title: '订单状态',
		key: 'status',
		width: 110,
		render: (row) => ({ pending: '待支付', paid: '已支付', failed: '支付失败' })[row.status],
	},
	{
		title: '最近支付尝试',
		key: 'latest_attempt',
		width: 180,
		render: (row) =>
			row.latest_attempt
				? `第 ${row.latest_attempt.attempt_number} 次 · ${row.latest_attempt.status}`
				: '未尝试',
	},
	{ title: '支付次数', key: 'attempts_count', width: 100 },
	{
		title: '下单时间',
		key: 'created_at',
		width: 190,
		render: (row) => formatNullableDateTime(row.created_at),
	},
	{
		title: '支付时间',
		key: 'paid_at',
		width: 190,
		render: (row) => formatNullableDateTime(row.paid_at),
	},
];

const actionColumn: BasicColumn<AdminPaymentOrder> = {
	title: '操作',
	key: 'action',
	width: 100,
	fixed: 'right',
	render: () =>
		h(TableAction, {
			style: 'text',
			actions: [{ label: '只读记录', disabled: true }],
		}),
};

const table: ITableActions<AdminPaymentOrder> = {
	columns,
	actionColumn,
	reloadTable: () => {
		listError.value = '';
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const fields = getFieldsValue() ?? {};
		const orderId = String(fields.order_id ?? '').trim();
		const storeId = String(fields.store_id ?? '').trim();
		return getPaymentOrderPage({
			...(orderId ? { order_id: orderId } : {}),
			...(storeId ? { store_id: storeId } : {}),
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
	<n-card title="订单管理" :bordered="false">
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
			@fetch-error="listError = '订单列表加载失败，请稍后重试。'"
		/>
	</n-card>
</template>
