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
	formatAiTaskCreatorAndStore,
	formatAiTaskCreatedAt,
	getAiTaskDurationTone,
	formatOutputTps,
	formatSecondsMs,
	formatTokenSummary,
	projectSafeAiTaskDetail,
	projectSafeAiTaskRows,
	sanitizeAiTaskFilters,
	type SafeAiTaskDetail,
	type SafeAiTaskRow,
} from '@/utils/adminAiTasks';
import RecognitionDetail from './components/RecognitionDetail.vue';
import SubjectAnalysisDetail from './components/SubjectAnalysisDetail.vue';
import OutfitDetail from './components/OutfitDetail.vue';
import TryOnDetail from './components/TryOnDetail.vue';
import TaskPhotoThumbnails from './components/TaskPhotoThumbnails.vue';

type Category = 'recognition' | 'subject_analysis' | 'outfit' | 'try_on';

const route = useRoute();
const category = computed<Category>(() => {
	const value = route.meta.category;
	return value === 'outfit' || value === 'subject_analysis' || value === 'try_on'
		? value
		: 'recognition';
});
const pageTitle = computed(() => {
	if (category.value === 'outfit') return '穿搭生成';
	if (category.value === 'try_on') return '虚拟试穿';
	if (category.value === 'subject_analysis') return '主体分析';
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
	...(category.value === 'outfit'
		? [
				{
					field: 'operation',
					label: '操作',
					component: 'NSelect',
					componentProps: {
						options: operationOptions.value,
						clearable: true,
						placeholder: '全部操作',
					},
				} as FormSchema,
			]
		: []),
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
	plan: '穿搭方案',
	mannequin_render: '假人展示图',
};
function formatDate(value: string | null): string {
	return formatAiTaskCreatedAt(value);
}

function formatCreator(row: SafeAiTaskRow): string {
	return formatAiTaskCreatorAndStore(row.creatorName, row.storeName);
}

function renderPhotos(refs: string[], emptyText = '无照片') {
	return h(TaskPhotoThumbnails, { sources: refs, emptyText });
}

function visualInputEmptyText(row: SafeAiTaskRow) {
	if (row.status === 'pending') return '任务等待中';
	if (row.status === 'processing') return '任务处理中';
	if (row.status === 'failed') return '任务失败，无输入图';
	return '拼接输入未留存';
}

function visualOutputEmptyText(row: SafeAiTaskRow) {
	if (row.status === 'pending') return '任务等待中';
	if (row.status === 'processing') return '任务处理中';
	if (row.status === 'failed') return '任务失败，无输出图';
	return '生成输出未留存';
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
	{ title: '任务 ID', key: 'id', width: 80, render: (row) => row.id ?? '未提供' },
	{
		title: '创建时间',
		key: 'createdAt',
		width: 140,
		render: (row) => formatDate(row.createdAt),
	},
	{
		title: '发起人 / 门店',
		key: 'creator',
		width: 130,
		render: (row) => formatCreator(row),
	},
	{
		title: '操作',
		key: 'operation',
		width: 120,
		ifShow: () => category.value === 'outfit',
		render: (row) => (row.operation ? (operationLabels[row.operation] ?? '未提供') : '未提供'),
	},
	{
		title: '状态',
		key: 'status',
		width: 90,
		render: (row) =>
			h(
				'span',
				{ class: row.status === 'failed' ? 'text-red-500' : '' },
				row.status ? statusLabels[row.status] : '未提供'
			),
	},
	{
		title: 'Token',
		key: 'tokens',
		width: 110,
		ifShow: () => category.value !== 'try_on',
		render: (row: SafeAiTaskRow) => {
			const summary = formatTokenSummary(row.inputTokens, row.outputTokens);
			return h('div', [
				h('div', { class: 'text-green-600' }, summary.input),
				h('div', { class: 'text-red-600' }, summary.output),
			]);
		},
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '耗时',
		key: 'duration',
		width: 150,
		render: (row) => {
			const tone = getAiTaskDurationTone(row.totalMs);
			const toneClass =
				tone === 'danger'
					? 'text-red-600'
					: tone === 'warning'
						? 'text-amber-600'
						: tone === 'normal'
							? 'text-green-600'
							: '';
			return h('div', [
				h('div', `首字 ${formatSecondsMs(row.firstByteMs)}s`),
				h('div', { class: toneClass }, `总耗时 ${formatSecondsMs(row.totalMs)}s`),
				...(category.value === 'try_on'
					? []
					: [h('div', `TPS ${formatOutputTps(row.outputTokens, row.totalMs)} tok/s`)]),
			]);
		},
	},
	{
		title: '输入',
		key: 'inputPhotos',
		width: 200,
		ifShow: () => category.value === 'try_on',
		render: (row: SafeAiTaskRow) => renderPhotos(row.inputPhotoRefs, visualInputEmptyText(row)),
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '输出',
		key: 'outputPhotos',
		width: 100,
		ifShow: () => category.value === 'try_on',
		render: (row: SafeAiTaskRow) =>
			renderPhotos(row.outputPhotoRefs, visualOutputEmptyText(row)),
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '输入',
		key: 'mannequinInputPhotos',
		width: 200,
		ifShow: () => category.value === 'outfit',
		render: (row: SafeAiTaskRow) =>
			row.operation === 'mannequin_render'
				? renderPhotos(row.inputPhotoRefs, visualInputEmptyText(row))
				: h('span', { class: 'text-gray-400' }, '图生图输入'),
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '输出',
		key: 'mannequinOutputPhotos',
		width: 100,
		ifShow: () => category.value === 'outfit',
		render: (row: SafeAiTaskRow) =>
			row.operation === 'mannequin_render'
				? renderPhotos(row.outputPhotoRefs, visualOutputEmptyText(row))
				: h('span', { class: 'text-gray-400' }, '无图生图输出'),
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '照片',
		key: 'photos',
		width: 100,
		ifShow: () => category.value !== 'outfit' && category.value !== 'try_on',
		render: (row: SafeAiTaskRow) => renderPhotos(row.photoRefs, '无照片'),
	} as BasicColumn<SafeAiTaskRow>,
	{
		title: '错误摘要',
		key: 'errorMessage',
		width: 140,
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
		if (category.value === 'recognition') {
			filters.operation = 'recognition';
		} else if (category.value === 'subject_analysis') {
			filters.operation = 'subject_recognition';
		} else if (category.value === 'try_on') {
			filters.operation = 'try_on';
		}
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

function renderDetail(row: SafeAiTaskRow) {
	if (row.id === null) return h('p', '任务 ID 未提供，无法读取详情。');
	if (detailLoading.value[row.id])
		return h('p', { class: 'py-3 text-gray-500' }, '正在读取详情...');
	if (detailErrors.value[row.id]) {
		return h('n-alert', { type: 'warning', title: detailErrors.value[row.id] });
	}
	const detail = detailCache.value[row.id];
	if (!detail) return h('p', { class: 'py-3 text-gray-500' }, '详情尚未加载。');

	if (category.value === 'recognition') {
		return h(RecognitionDetail, { detail });
	}
	if (category.value === 'subject_analysis') {
		return h(SubjectAnalysisDetail, { detail });
	}
	if (category.value === 'outfit') {
		return h(OutfitDetail, { detail });
	}
	return h(TryOnDetail, { detail });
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
