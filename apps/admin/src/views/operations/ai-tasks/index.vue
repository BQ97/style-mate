<script setup lang="ts">
import { computed, h, shallowRef } from 'vue';
import { useRoute } from 'vue-router';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import { RemoteSelect } from '@/components/RemoteSelect';
import { BasicTable, type BasicColumn, type TableActionType } from '@/components/Table';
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
	if (category.value === 'outfit') return '穿搭生成';
	if (category.value === 'try_on') return '虚拟试穿';
	return '衣物识别';
});
const fixedTaskType = computed(() =>
	category.value === 'outfit' ? 'outfit' : category.value === 'try_on' ? 'try_on' : 'recognition'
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
const expandedRowKeys = shallowRef<Array<string | number>>([]);
const detailCache = shallowRef<Record<number, SafeAiTaskDetail>>({});
const detailLoading = shallowRef<Record<number, boolean>>({});
const detailErrors = shallowRef<Record<number, string>>({});
const taskRows = shallowRef<SafeAiTaskRow[]>([]);

const statusLabels: Record<string, string> = {
	pending: '等待中',
	processing: '处理中',
	succeeded: '已成功',
	failed: '失败',
	interrupted: '中断',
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
	{
		type: 'expand',
		key: 'expand',
		width: 48,
		fixed: 'left',
		expandable: (row) => row.id !== null,
		renderExpand: (row) => renderDetail(row),
	},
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

const table: ITableActions<SafeAiTaskRow> = {
	columns,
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
			const rows = projectSafeAiTaskRows(result.data, result.current_page, result.per_page);
			taskRows.value = rows;
			return {
				...result,
				data: rows,
			};
		} catch {
			taskRows.value = [];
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

const scrollX = computed(() =>
	columns.reduce((sum, column) => sum + (Number(column.width) || 0), 0)
);

function rowKey(row: Recordable): string {
	const task = row as SafeAiTaskRow;
	return task.id === null ? `missing-${task.displayKey}` : String(task.id);
}

function onExpandedRowKeys(keys: Array<string | number>) {
	expandedRowKeys.value = keys
		.map((key) => String(key))
		.filter((key) => Number.isSafeInteger(Number(key)) && Number(key) > 0);

	for (const id of expandedRowKeys.value) {
		const row = taskRows.value.find((item) => item.id !== null && String(item.id) === id);
		if (row) void loadDetail(row);
	}
}

function formatBytes(value: number | null): string {
	if (value === null) return '未提供';
	if (value < 1024) return `${value} B`;
	if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`;
	return `${(value / (1024 * 1024)).toFixed(1)} MB`;
}

function formatJson(value: unknown): string {
	if (value === null || value === undefined) return '未提供';
	try {
		return JSON.stringify(value, null, 2);
	} catch {
		return '无法展示';
	}
}

function renderDetail(row: SafeAiTaskRow) {
	if (row.id === null) return h('p', '任务 ID 未提供，无法读取详情。');
	if (detailLoading.value[row.id])
		return h('p', { class: 'py-3 text-gray-500' }, '正在读取详情...');
	if (detailErrors.value[row.id]) {
		return h('n-alert', { type: 'warning', title: detailErrors.value[row.id] });
	}
	const detail = detailCache.value[row.id];
	if (!detail) return h('p', { class: 'py-3 text-gray-500' }, '详情尚未加载。');

	const attemptRows = detail.attempts.map((attempt) =>
		h('div', { class: 'rounded border p-3', key: attempt.attemptNumber ?? undefined }, [
			h('div', { class: 'font-medium' }, `第 ${attempt.attemptNumber ?? '—'} 次调用`),
			h(
				'div',
				`供应商 / 模型：${attempt.provider ?? '未提供'} / ${attempt.model ?? '未提供'}`
			),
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

	const modelCallRows = detail.modelCalls.map((call) =>
		h(
			'div',
			{
				class: 'rounded border p-3',
				key: `${call.attemptId ?? 'none'}-${call.stepNumber ?? 0}-${call.sentAt ?? ''}`,
			},
			[
				h(
					'div',
					{ class: 'font-medium' },
					`请求 ${call.stepNumber ?? 0} · ${call.operation ? operationLabels[call.operation] : '未提供'}`
				),
				h('div', `供应商 / 模型：${call.provider ?? '未提供'} / ${call.model ?? '未提供'}`),
				h(
					'div',
					`状态：${call.status ? statusLabels[call.status] : '未提供'} · HTTP ${call.httpStatus ?? '未提供'}`
				),
				h(
					'div',
					`耗时：发送后 ${call.durationMs === null ? '未提供' : `${call.durationMs} ms`}；首字节 ${call.firstByteMs === null ? '未提供' : `${call.firstByteMs} ms`}；总耗时 ${call.totalMs === null ? '未提供' : `${call.totalMs} ms`}`
				),
				h(
					'div',
					`Token：输入 ${call.inputTokens ?? '未提供'} / 输出 ${call.outputTokens ?? '未提供'}`
				),
				h(
					'div',
					call.costAmount !== null && call.costCurrency
						? `费用：${call.costAmount} ${call.costCurrency}`
						: '费用：未提供'
				),
				h(
					'div',
					`提示词：${call.promptLength ?? '未提供'} 字；代理：${call.proxyUsed === null ? '未提供' : call.proxyUsed ? '是' : '否'}`
				),
				h(
					'div',
					`图片：${call.processedImageCount ?? '未提供'} 张；处理后大小：${formatBytes(call.processedInputBytes)}`
				),
				h(
					'div',
					call.processedDimensions.length
						? `尺寸：${call.processedDimensions.map((size) => `${size.width}x${size.height}`).join('、')}`
						: '尺寸：未提供'
				),
				h('div', `Trace ID：${call.traceId ?? '未提供'}`),
				h('div', `错误：${call.errorCode ?? '无'}；安全码：${call.errorCode ?? '无'}`),
				h('div', { class: 'mt-2 font-medium' }, '最终提示词'),
				h(
					'pre',
					{
						class: 'mt-1 max-h-40 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs',
					},
					call.finalPrompt ?? '未提供'
				),
				h('div', { class: 'mt-2 font-medium' }, '实际图片引用'),
				h(
					'pre',
					{
						class: 'mt-1 max-h-32 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs',
					},
					formatJson(call.imageReferences.length ? call.imageReferences : null)
				),
				h('div', { class: 'mt-2 font-medium' }, '推理参数'),
				h(
					'pre',
					{
						class: 'mt-1 max-h-32 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs',
					},
					formatJson(call.inferenceParameters)
				),
				h('div', { class: 'mt-2 font-medium' }, '逐次响应结果'),
				h(
					'pre',
					{
						class: 'mt-1 max-h-48 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs',
					},
					formatJson(call.responseResult)
				),
			]
		)
	);

	const business = detail.businessDetail;
	const businessRows = [
		business.attributes !== null
			? h('div', `衣物属性：${formatJson(business.attributes)}`)
			: null,
		business.garmentImageStatus
			? h('div', `衣物图片状态：${business.garmentImageStatus}`)
			: null,
		business.pose !== null ? h('div', `姿态：${formatJson(business.pose)}`) : null,
		business.framing !== null ? h('div', `构图：${formatJson(business.framing)}`) : null,
		business.background !== null ? h('div', `背景：${formatJson(business.background)}`) : null,
		business.currentClothing.length
			? h('div', `当前服装：${formatJson(business.currentClothing)}`)
			: null,
		business.subjectImageStatus
			? h('div', `主体图片状态：${business.subjectImageStatus}`)
			: null,
		business.items.length ? h('div', `方案单品：${formatJson(business.items)}`) : null,
		business.description ? h('div', `方案说明：${business.description}`) : null,
		business.imageStatus ? h('div', `生成图状态：${business.imageStatus}`) : null,
		business.imageRef ? h('div', `生成图引用：${business.imageRef}`) : null,
		business.garmentReferenceCount !== null
			? h('div', `衣物引用数量：${business.garmentReferenceCount}`)
			: null,
	].filter((item) => item !== null);

	return h('div', { class: 'space-y-3 p-3' }, [
		h('div', { class: 'grid gap-2 md:grid-cols-3' }, [
			h('div', `操作：${detail.operation ? operationLabels[detail.operation] : '未提供'}`),
			h('div', `状态：${detail.status ? statusLabels[detail.status] : '未提供'}`),
			h('div', `方案 ID：${detail.outfitId ?? '未提供'}`),
		]),
		h('div', `错误：${detail.errorMessage ?? '无'}`),
		h('div', { class: 'font-medium' }, '业务结果'),
		h(
			'div',
			{ class: 'rounded border p-3' },
			businessRows.length ? businessRows : [h('p', '暂无可展示的业务详情。')]
		),
		h('div', { class: 'font-medium' }, `任务尝试（${detail.recordedAttemptCount} 次）`),
		h(
			'div',
			{ class: 'grid gap-3 lg:grid-cols-2' },
			attemptRows.length ? attemptRows : [h('p', '暂无模型调用记录。')]
		),
		h('div', { class: 'font-medium' }, `逐次真实请求（${detail.recordedModelCallCount} 次）`),
		h(
			'div',
			{ class: 'grid gap-3 lg:grid-cols-2' },
			modelCallRows.length ? modelCallRows : [h('p', '暂无逐次模型调用记录。')]
		),
	]);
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
			:request="table.loadDataTable"
			:scroll-x="scrollX"
			:row-key="rowKey"
			:expanded-row-keys="expandedRowKeys"
			@update:expanded-row-keys="onExpandedRowKeys"
		/>
	</n-card>
</template>
