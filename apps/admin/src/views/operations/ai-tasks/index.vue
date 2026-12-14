<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { useRoute } from 'vue-router';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { RemoteSelect } from '@/components/RemoteSelect';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import { getCustomerPage } from '@/api/admin/customers';
import { getEmployeePage } from '@/api/admin/employees';
import { getStorePage } from '@/api/admin/stores';
import type { ITableActions } from '/#/utils';
import { getAdminAiTask, getAdminAiTaskPage } from '@/api/admin/aiTasks';
import {
	buildAiTaskPageParams,
	projectSafeAiTaskDetail,
	projectSafeAiTaskRows,
	sanitizeAiTaskFilters,
	type SafeAiTaskDetail,
	type SafeAiTaskRow,
} from '@/utils/adminAiTasks';

type Category = 'recognition' | 'outfit' | 'try_on';

const route = useRoute();
const category = computed<Category>(() => {
	const value = route.meta.category;
	return value === 'outfit' || value === 'try_on' ? value : 'recognition';
});
const pageTitle = computed(() => {
	if (category.value === 'outfit') return 'AI 穿搭生成';
	if (category.value === 'try_on') return '虚拟试穿';
	return '衣物识别';
});
const fixedTaskType = computed(() =>
	category.value === 'outfit'
		? 'outfit'
		: category.value === 'try_on'
			? 'try_on'
			: 'recognition'
);

const taskStatusOptions = [
	{ label: '等待中', value: 'pending' },
	{ label: '处理中', value: 'processing' },
	{ label: '已成功', value: 'succeeded' },
	{ label: '失败', value: 'failed' },
];
const operationOptions = computed(() => {
	if (category.value === 'outfit') {
		return [
			{ label: '穿搭方案', value: 'plan' },
			{ label: '假人展示图', value: 'mannequin_render' },
		];
	}
	if (category.value === 'try_on') {
		return [
			{ label: '主体分析', value: 'subject_recognition' },
			{ label: '虚拟试穿', value: 'try_on' },
		];
	}
	return [{ label: '衣物识别', value: 'recognition' }];
});

const searchSchemas: FormSchema[] = [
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
		label: '状态',
		component: 'NSelect',
		componentProps: {
			options: taskStatusOptions,
			clearable: true,
			placeholder: '全部状态',
		},
	},
	{
		field: 'operation',
		label: '操作',
		component: 'NSelect',
		componentProps: {
			options: operationOptions.value,
			clearable: true,
			placeholder: '全部操作',
		},
	},
	{
		field: 'created_by_employee_id',
		label: '员工',
		component: RemoteSelect,
		componentProps: {
			placeholder: '搜索并选择员工',
			labelField: 'mobile',
			valueField: 'id',
			searchField: 'keyword',
			loadOptionsApi: getEmployeePage,
		},
	},
	{
		field: 'created_by_customer_id',
		label: '客户',
		component: RemoteSelect,
		componentProps: {
			placeholder: '搜索并选择客户',
			labelField: 'mobile',
			valueField: 'id',
			searchField: 'keyword',
			loadOptionsApi: getCustomerPage,
		},
	},
	{
		field: 'created_range',
		label: '创建日期',
		component: 'NDatePicker',
		componentProps: {
			type: 'daterange',
			format: 'yyyy-MM-dd',
			startPlaceholder: '开始日期',
			endPlaceholder: '结束日期',
			clearable: true,
		},
	},
];

const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	layout: 'inline',
	gridProps: { cols: 4, xGap: 16 },
	showAdvancedButton: true,
});

const tableRef = shallowRef<TableActionType | null>(null);
const listError = shallowRef('');
const expandedRowKeys = shallowRef<number[]>([]);
const detailCache = shallowRef<Record<number, SafeAiTaskDetail>>({});
const detailLoading = shallowRef<Record<number, boolean>>({});
const detailErrors = shallowRef<Record<number, string>>({});

const statusLabels: Record<string, string> = {
	pending: '等待中',
	processing: '处理中',
	succeeded: '已成功',
	failed: '失败',
};
const operationLabels: Record<string, string> = {
	recognition: '衣物识别',
	subject_recognition: '主体分析',
	plan: '穿搭方案',
	mannequin_render: '假人展示图',
	try_on: '虚拟试穿',
};

function formatDate(value: string | null): string {
	return value ? value.replace('T', ' ').replace('Z', '') : '未提供';
}

const columns: BasicColumn<SafeAiTaskRow>[] = [
	{ title: '任务 ID', key: 'id', width: 100, render: (row) => row.id ?? '未提供' },
	{
		title: '创建时间',
		key: 'createdAt',
		width: 180,
		render: (row) => formatDate(row.createdAt),
	},
	{
		title: '发起人 / 门店',
		key: 'creator',
		width: 170,
		render: (row) => {
			const creator =
				row.creatorType === 'employee'
					? `员工 ${row.creatorId ?? '未提供'}`
					: row.creatorType === 'customer'
						? `客户 ${row.creatorId ?? '未提供'}`
						: '未提供';
			return `${creator} / 门店 ${row.storeId ?? '未提供'}`;
		},
	},
	{
		title: '操作',
		key: 'operation',
		width: 150,
		render: (row) => (row.operation ? operationLabels[row.operation] : '未提供'),
	},
	{
		title: '状态',
		key: 'status',
		width: 110,
		render: (row) =>
			h(
				'span',
				{ class: row.status === 'failed' ? 'text-red-500' : '' },
				row.status ? statusLabels[row.status] : '未提供'
			),
	},
	{
		title: '模型调用',
		key: 'attemptCount',
		width: 110,
		render: (row) => row.recordedAttemptCount,
	},
	{
		title: '最近模型',
		key: 'lastModel',
		width: 180,
		render: (row) => row.lastModel ?? '未提供',
	},
	{
		title: '错误摘要',
		key: 'errorMessage',
		width: 220,
		render: (row) => row.errorMessage ?? '无',
	},
];

async function loadDetail(row: SafeAiTaskRow) {
	if (row.id === null || detailCache.value[row.id]) return;
	detailLoading.value = { ...detailLoading.value, [row.id]: true };
	detailErrors.value = { ...detailErrors.value, [row.id]: '' };
	try {
		const response = await getAdminAiTask(row.id);
		const detail = projectSafeAiTaskDetail(response);
		if (!detail) {
			detailErrors.value = {
				...detailErrors.value,
				[row.id]: '详情响应中没有可展示的任务数据。',
			};
			return;
		}
		detailCache.value = { ...detailCache.value, [row.id]: detail };
	} catch {
		detailErrors.value = {
			...detailErrors.value,
			[row.id]: '任务详情暂不可用，请确认管理员权限或稍后重试。',
		};
	} finally {
		detailLoading.value = { ...detailLoading.value, [row.id]: false };
	}
}

function toggleExpand(row: SafeAiTaskRow) {
	if (row.id === null) return;
	const exists = expandedRowKeys.value.includes(row.id);
	expandedRowKeys.value = exists
		? expandedRowKeys.value.filter((id) => id !== row.id)
		: [...expandedRowKeys.value, row.id];
	if (!exists) void loadDetail(row);
}

const actionColumn: BasicColumn<SafeAiTaskRow> = {
	title: '操作',
	key: 'action',
	width: 110,
	fixed: 'right',
	render: (row) =>
		h(TableAction, {
			style: 'text',
			actions: [
				{
					label: row.id !== null && expandedRowKeys.value.includes(row.id)
						? '收起'
						: '展开',
					disabled: row.id === null,
					onClick: () => toggleExpand(row),
				},
			],
		}),
};

const table: ITableActions<SafeAiTaskRow> = {
	columns,
	actionColumn,
	reloadTable: () => {
		expandedRowKeys.value = [];
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const filters = sanitizeAiTaskFilters(getFieldsValue());
		const params = buildAiTaskPageParams(page, {
			...filters,
			task_type: fixedTaskType.value,
		});

		try {
			const result = await getAdminAiTaskPage(params);
			return {
				...result,
				data: projectSafeAiTaskRows(result.data, result.current_page, result.per_page),
			};
		} catch {
			listError.value = '任务列表暂不可用，请确认管理员权限或稍后重试。';
			return {
				data: [],
				total: 0,
				current_page: Number(params.current_page),
				per_page: Number(params.per_page),
				last_page: 1,
			};
		}
	},
};

const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + (Number(column.width) || 0), 0) +
		(Number(actionColumn.width) || 0)
);

function rowKey(row: Recordable): string {
	const task = row as SafeAiTaskRow;
	return task.id === null ? `missing-${task.displayKey}` : String(task.id);
}

function onExpandedRowKeys(keys: Array<string | number>) {
	expandedRowKeys.value = keys
		.map((key) => (typeof key === 'number' ? key : Number(key)))
		.filter((key) => Number.isSafeInteger(key) && key > 0);
}

function renderDetail(row: SafeAiTaskRow) {
	if (row.id === null) return h('p', '任务 ID 未提供，无法读取详情。');
	if (detailLoading.value[row.id]) return h('p', { class: 'py-3 text-gray-500' }, '正在读取详情...');
	if (detailErrors.value[row.id]) {
		return h('n-alert', { type: 'warning', title: detailErrors.value[row.id] });
	}
	const detail = detailCache.value[row.id];
	if (!detail) return h('p', { class: 'py-3 text-gray-500' }, '详情尚未加载。');

	const attemptRows = detail.attempts.map((attempt) =>
		h('div', { class: 'rounded border p-3', key: attempt.attemptNumber ?? undefined }, [
			h('div', { class: 'font-medium' }, `第 ${attempt.attemptNumber ?? '—'} 次调用`),
			h('div', `供应商 / 模型：${attempt.provider ?? '未提供'} / ${attempt.model ?? '未提供'}`),
			h('div', `状态：${attempt.status ? statusLabels[attempt.status] : '未提供'}`),
			h(
				'div',
				`耗时：${attempt.durationSeconds === null ? '未提供' : `${attempt.durationSeconds} 秒`}`
			),
			h(
				'div',
				`Token：输入 ${attempt.inputTokens ?? '未提供'} / 输出 ${attempt.outputTokens ?? '未提供'}`
			),
			h(
				'div',
				attempt.costAmount !== null && attempt.costCurrency
					? `费用：${attempt.costAmount} ${attempt.costCurrency}`
					: '费用：未提供'
			),
			h('div', `错误：${attempt.errorCode ?? '无'}`),
		])
	);

	return h('div', { class: 'space-y-3 p-3' }, [
		h('div', { class: 'grid gap-2 md:grid-cols-3' }, [
			h('div', `操作：${detail.operation ? operationLabels[detail.operation] : '未提供'}`),
			h('div', `状态：${detail.status ? statusLabels[detail.status] : '未提供'}`),
			h('div', `方案 ID：${detail.outfitId ?? '未提供'}`),
		]),
		h('div', `错误：${detail.errorMessage ?? '无'}`),
		h('div', { class: 'font-medium' }, `模型调用（${detail.recordedAttemptCount} 次）`),
		h(
			'div',
			{ class: 'grid gap-3 lg:grid-cols-2' },
			attemptRows.length ? attemptRows : [h('p', '暂无模型调用记录。')]
		),
	]);
}

function rowProps(row: SafeAiTaskRow) {
	return {
		style: row.id !== null ? 'cursor: pointer;' : '',
		onClick: () => toggleExpand(row),
	};
}
</script>

<template>
	<n-card :title="pageTitle" :bordered="false">
		<BasicForm
			@register="registerSearch"
			@submit="table.reloadTable"
			@reset="table.reloadTable"
		/>
		<n-alert v-if="listError" class="my-3" type="warning" :title="listError" />
		<BasicTable
			ref="tableRef"
			class="mt-4"
			:columns="table.columns"
			:action-column="table.actionColumn"
			:request="table.loadDataTable"
			:scroll-x="scrollX"
			:row-key="rowKey"
			:expanded-row-keys="expandedRowKeys"
			:render-expand="renderDetail"
			:row-props="rowProps"
			@update:expanded-row-keys="onExpandedRowKeys"
		/>
	</n-card>
</template>
