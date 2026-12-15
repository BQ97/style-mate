<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { DialogForm, type DialogFormRef } from '@/components/DialogForm';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import {
	createSubscriptionPlan,
	getSubscriptionPlanPage,
	updateSubscriptionPlan,
	type AdminSubscriptionPlan,
	type SaveSubscriptionPlanInput,
} from '@/api/admin/plans';
import { formatNullableDateTime } from '@/utils/dateUtil';
import type { ITableActions } from '/#/utils';

interface SubscriptionPlanFormValues extends Omit<SaveSubscriptionPlanInput, 'benefits'> {
	benefits_text: string;
}

const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const listError = shallowRef('');
const rowKey = (row: Recordable) => String(row.id);

const searchSchemas: FormSchema[] = [
	{
		field: 'status',
		label: '套餐状态',
		component: 'NSelect',
		componentProps: {
			placeholder: '全部状态',
			clearable: true,
			options: [
				{ label: '草稿', value: 'draft' },
				{ label: '已上架', value: 'published' },
				{ label: '已下架', value: 'unpublished' },
			],
		},
	},
];

const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 90,
});

const baseEditSchemas: FormSchema[] = [
	{
		field: 'code',
		label: '套餐编码',
		component: 'NInput',
		componentProps: { placeholder: '仅创建时填写，如 annual', maxlength: 64 },
		rules: [{ required: true, message: '请输入套餐编码', trigger: ['input', 'blur'] }],
	},
	{
		field: 'name',
		label: '套餐名称',
		component: 'NInput',
		componentProps: { placeholder: '请输入套餐名称', maxlength: 100 },
		rules: [{ required: true, message: '请输入套餐名称', trigger: ['input', 'blur'] }],
	},
	{
		field: 'duration_label',
		label: '期限说明',
		component: 'NInput',
		componentProps: { placeholder: '如：一年', maxlength: 100 },
		rules: [{ required: true, message: '请输入期限说明', trigger: ['input', 'blur'] }],
	},
	{
		field: 'duration_days',
		label: '生效天数',
		component: 'NInputNumber',
		componentProps: { min: 1, max: 3650, precision: 0, placeholder: '可留空' },
	},
	{
		field: 'display_price',
		label: '展示价格',
		component: 'NInputNumber',
		componentProps: { min: 0, precision: 2, placeholder: '请输入展示价格' },
	},
	{
		field: 'currency',
		label: '币种',
		component: 'NInput',
		componentProps: { maxlength: 3, placeholder: 'CNY' },
	},
	{
		field: 'sort_order',
		label: '排序值',
		component: 'NInputNumber',
		componentProps: { min: 0, precision: 0, placeholder: '数值越小越靠前' },
	},
	{
		field: 'status',
		label: '上架状态',
		component: 'NSelect',
		componentProps: {
			options: [
				{ label: '草稿', value: 'draft' },
				{ label: '已上架', value: 'published' },
				{ label: '已下架', value: 'unpublished' },
			],
		},
	},
	{
		field: 'description',
		label: '套餐说明',
		component: 'NInputTextArea',
		componentProps: { placeholder: '面向门店展示的说明', autosize: { minRows: 2, maxRows: 4 } },
	},
	{
		field: 'benefits_text',
		label: '权益说明',
		component: 'NInputTextArea',
		componentProps: {
			placeholder: '每行填写一项权益说明',
			autosize: { minRows: 3, maxRows: 6 },
		},
	},
];

const columns: BasicColumn<AdminSubscriptionPlan>[] = [
	{ title: 'ID', key: 'id', width: 80 },
	{ title: '套餐编码', key: 'code', width: 150 },
	{ title: '套餐名称', key: 'name', width: 180 },
	{ title: '期限', key: 'duration_label', width: 120 },
	{
		title: '生效天数',
		key: 'duration_days',
		width: 100,
		render: (row) => (row.duration_days ? `${row.duration_days} 天` : '未设置'),
	},
	{
		title: '展示价格',
		key: 'display_price',
		width: 130,
		render: (row) => `${row.currency} ${row.display_price}`,
	},
	{
		title: '权益说明',
		key: 'benefits',
		width: 250,
		render: (row) => row.benefits.join('、') || '—',
	},
	{ title: '排序', key: 'sort_order', width: 80 },
	{
		title: '状态',
		key: 'status',
		width: 100,
		render: (row) =>
			({ draft: '草稿', published: '已上架', unpublished: '已下架' })[row.status],
	},
	{
		title: '首次上架时间',
		key: 'published_at',
		width: 190,
		render: (row) => formatNullableDateTime(row.published_at),
	},
];

function openForm(row?: AdminSubscriptionPlan) {
	const editSchemas = row
		? baseEditSchemas.filter((schema) => schema.field !== 'code')
		: baseEditSchemas;

	formRef.value?.openModal({
		title: row ? '编辑套餐' : '新增套餐',
		param: row
			? {
					...row,
					benefits_text: row.benefits.join('\n'),
				}
			: {
					duration_days: null,
					benefits_text: '',
					display_price: 0,
					currency: 'CNY',
					sort_order: 0,
					status: 'draft',
					description: '',
				},
		formConfig: () => ({
			schemas: editSchemas,
			labelWidth: 90,
			gridProps: { cols: 2 },
		}),
		submitApi: (values: SubscriptionPlanFormValues) => {
			const data: SaveSubscriptionPlanInput = {
				name: values.name.trim(),
				description: values.description?.trim() || null,
				duration_label: values.duration_label.trim(),
				duration_days: values.duration_days ?? null,
				benefits: values.benefits_text
					.split('\n')
					.map((benefit) => benefit.trim())
					.filter(Boolean),
				display_price: values.display_price ?? 0,
				currency: values.currency.trim().toUpperCase(),
				sort_order: values.sort_order ?? 0,
				status: values.status,
			};

			return row
				? updateSubscriptionPlan(row.id, data)
				: createSubscriptionPlan({ ...data, code: values.code?.trim() ?? '' });
		},
	});
}

const actionColumn: BasicColumn<AdminSubscriptionPlan> = {
	title: '操作',
	key: 'action',
	width: 100,
	fixed: 'right',
	render: (row) =>
		h(TableAction, {
			style: 'text',
			actions: [{ label: '编辑', onClick: () => openForm(row) }],
		}),
};

const table: ITableActions<AdminSubscriptionPlan> = {
	columns,
	actionColumn,
	reloadTable: () => {
		listError.value = '';
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const status = getFieldsValue()?.status;
		return getSubscriptionPlanPage({
			...(status ? { status } : {}),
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
	<n-card title="套餐管理" :bordered="false">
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
			@fetch-error="listError = '套餐目录加载失败，请稍后重试。'"
		>
			<template #toolbar>
				<n-button type="primary" @click="openForm()">新增套餐</n-button>
			</template>
		</BasicTable>
		<DialogForm ref="formRef" @success="table.reloadTable" />
	</n-card>
</template>
