<script setup lang="ts">
import { h, onMounted, shallowRef } from 'vue';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
import {
	BasicTable,
	TableAction,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import type { ITableActions } from '/#/utils';
import {
	getAdminAiConfig,
	getAdminAiTask,
	getAdminAiTaskPage,
} from '@/api/admin/aiTasks';
import {
	buildAiTaskPageParams,
	isValidAiTaskId,
	projectSafeAiConfig,
	projectSafeAiTaskDetail,
	projectSafeAiTaskRows,
	sanitizeAiTaskFilters,
	type SafeAiConfigStatus,
	type SafeAiTaskRow,
} from '@/utils/adminAiTasks';

const taskStatusOptions = [
	{ label: '等待中', value: 'pending' },
	{ label: '处理中', value: 'processing' },
	{ label: '已成功', value: 'succeeded' },
	{ label: '失败', value: 'failed' },
];
const taskTypeOptions = [
	{ label: '衣物识别', value: 'recognition' },
	{ label: '虚拟试穿', value: 'try_on' },
	{ label: '穿搭任务', value: 'outfit' },
];
const operationOptions = [
	{ label: '衣物识别', value: 'recognition' },
	{ label: '穿搭方案', value: 'plan' },
	{ label: '假人展示图', value: 'mannequin_render' },
	{ label: '虚拟试穿', value: 'try_on' },
];

const searchSchemas: FormSchema[] = [
	{
		field: 'store_id',
		label: '门店 ID',
		component: 'NInputNumber',
		componentProps: { min: 1, precision: 0, placeholder: '门店 ID' },
	},
	{
		field: 'status',
		label: '状态',
		component: 'NSelect',
		componentProps: { options: taskStatusOptions, clearable: true, placeholder: '全部状态' },
	},
	{
		field: 'task_type',
		label: '任务类型',
		component: 'NSelect',
		componentProps: { options: taskTypeOptions, clearable: true, placeholder: '全部类型' },
	},
	{
		field: 'operation',
		label: '操作类型',
		component: 'NSelect',
		componentProps: { options: operationOptions, clearable: true, placeholder: '全部操作' },
	},
	{
		field: 'created_by_employee_id',
		label: '员工 ID',
		component: 'NInputNumber',
		componentProps: { min: 1, precision: 0, placeholder: '创建员工 ID' },
	},
	{
		field: 'created_by_customer_id',
		label: '客户 ID',
		component: 'NInputNumber',
		componentProps: { min: 1, precision: 0, placeholder: '创建客户 ID' },
	},
	{
		field: 'created_from',
		label: '创建日期',
		component: 'NInput',
		componentProps: { type: 'date', placeholder: 'YYYY-MM-DD' },
	},
];

const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	layout: 'inline',
	showAdvancedButton: true,
});

const tableRef = shallowRef<TableActionType | null>(null);
const listError = shallowRef('');
const detailHint = shallowRef('');
const detailError = shallowRef('');
const detailLoading = shallowRef(false);
const detailStatus = shallowRef<'idle' | 'loaded' | 'unavailable'>('idle');
const detailMetadata = shallowRef<ReturnType<typeof projectSafeAiTaskDetail>>(null);
const taskId = shallowRef<number | null>(null);
const capabilityError = shallowRef('');
const capabilityStatus = shallowRef<SafeAiConfigStatus | null>(null);

const taskStatusLabels: Record<string, string> = {
	pending: '等待中',
	processing: '处理中',
	succeeded: '已成功',
	failed: '失败',
};
const taskTypeLabels: Record<string, string> = {
	recognition: '衣物识别',
	try_on: '虚拟试穿',
	outfit: '穿搭任务',
};
const operationLabels: Record<string, string> = {
	recognition: '衣物识别',
	plan: '穿搭方案',
	mannequin_render: '假人展示图',
	try_on: '虚拟试穿',
};
const unavailableValue = '未提供或不符合已知范围';

const columns: BasicColumn<SafeAiTaskRow>[] = [
	{ title: '当前页序号', key: 'ordinal', width: 110 },
	{
		title: '状态',
		key: 'status',
		width: 120,
		render: (row) => (row.status ? taskStatusLabels[row.status] : unavailableValue),
	},
	{
		title: '任务类型',
		key: 'taskType',
		width: 130,
		render: (row) => (row.taskType ? taskTypeLabels[row.taskType] : unavailableValue),
	},
	{
		title: '操作类型',
		key: 'operation',
		width: 140,
		render: (row) => (row.operation ? operationLabels[row.operation] : unavailableValue),
	},
	{
		title: '门店 ID',
		key: 'storeId',
		width: 100,
		render: (row) => (row.storeId === null ? unavailableValue : row.storeId),
	},
	{
		title: '创建日期',
		key: 'createdFrom',
		width: 130,
		render: (row) => row.createdFrom ?? unavailableValue,
	},
];

const actionColumn: BasicColumn<SafeAiTaskRow> = {
	title: '操作',
	key: 'action',
	width: 150,
	fixed: 'right',
	render: () =>
		h(TableAction, {
			style: 'text',
			actions: [
				{
					label: '查询详情',
					onClick: () => {
						detailHint.value =
							'列表响应未约定任务 ID 字段，请在详情查询中输入已知任务 ID。';
					},
				},
			],
		}),
};

const table: ITableActions<SafeAiTaskRow> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable(page) {
		listError.value = '';
		const filters = sanitizeAiTaskFilters(getFieldsValue());
		const params = buildAiTaskPageParams(page, filters);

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

const detailFields = computed(() => {
	if (!detailMetadata.value) {
		return [];
	}

	const metadata = detailMetadata.value;
	return [
		{ label: '状态', value: metadata.status ? taskStatusLabels[metadata.status] : null },
		{ label: '任务类型', value: metadata.taskType ? taskTypeLabels[metadata.taskType] : null },
		{ label: '操作类型', value: metadata.operation ? operationLabels[metadata.operation] : null },
		{ label: '门店 ID', value: metadata.storeId },
		{ label: '创建日期', value: metadata.createdFrom },
	].filter((field) => field.value !== null);
});

function handleSearch() {
	table.reloadTable();
}

function handleReset() {
	table.reloadTable();
}

async function loadCapabilityStatus() {
	capabilityError.value = '';
	try {
		capabilityStatus.value = projectSafeAiConfig(await getAdminAiConfig());
	} catch {
		capabilityStatus.value = null;
		capabilityError.value = '能力配置暂不可用，请确认管理员权限或稍后重试。';
	}
}

async function lookupTaskDetail() {
	detailHint.value = '';
	detailError.value = '';
	detailMetadata.value = null;
	detailStatus.value = 'idle';

	if (!isValidAiTaskId(taskId.value)) {
		detailError.value = '请输入大于 0 的整数任务 ID。';
		return;
	}

	detailLoading.value = true;
	try {
		const response = await getAdminAiTask(taskId.value);
		detailMetadata.value = projectSafeAiTaskDetail(response);
		detailStatus.value = detailMetadata.value ? 'loaded' : 'unavailable';
	} catch {
		detailStatus.value = 'unavailable';
		detailError.value = '任务详情暂不可用，请确认任务 ID、管理员权限或稍后重试。';
	} finally {
		detailLoading.value = false;
	}
}

onMounted(() => {
	void loadCapabilityStatus();
});
</script>

<template>
	<n-card title="AI 任务运营" :bordered="false">
		<div class="space-y-4">
			<n-alert type="info" title="安全展示限制">
				仅显示通过白名单校验的状态、类型、操作、门店 ID 和日期。API 文档未定义任务响应字段，
				因此不展示任务 ID、诊断原文、输入/结果、图片引用或任何未识别字段。
			</n-alert>

			<n-card size="small" title="能力状态">
				<n-alert v-if="capabilityError" type="warning" :title="capabilityError" />
				<div v-else-if="capabilityStatus" class="space-y-2">
					<p>
						能力配置接口已响应；
						operations
						{{ capabilityStatus.operationsPresent ? '字段已返回' : '字段缺失' }}。
						其内部结构未在 API 契约中定义，未展示原始能力值。
					</p>
					<p>
						配额强制状态：
						{{
							capabilityStatus.quotaEnforced === null
								? '未提供有效布尔状态'
								: capabilityStatus.quotaEnforced
									? '已启用'
									: '未启用'
						}}
						。配额明细不展示且不可编辑。
					</p>
				</div>
				<p v-else>正在读取能力状态。</p>
			</n-card>

			<n-card size="small" title="任务列表">
				<BasicForm
					@register="registerSearch"
					@submit="handleSearch"
					@reset="handleReset"
				/>
				<n-alert
					v-if="listError"
					class="my-3"
					type="warning"
					:title="listError"
				/>
				<BasicTable
					ref="tableRef"
					class="mt-4"
					:columns="table.columns"
					:action-column="table.actionColumn"
					:request="table.loadDataTable"
					:scroll-x="scrollX"
					row-key="displayKey"
				/>
			</n-card>

			<n-card size="small" title="安全详情查询">
				<div class="flex flex-wrap items-center gap-3">
					<n-input-number
						v-model:value="taskId"
						:min="1"
						:precision="0"
						placeholder="输入任务 ID"
					/>
					<n-button
						type="primary"
						:loading="detailLoading"
						@click="lookupTaskDetail"
					>
						读取详情
					</n-button>
				</div>
				<p class="mt-2 text-gray-500">
					列表响应未文档化任务 ID 字段，详情只能通过已知的数字任务 ID 查询。
				</p>
				<n-alert
					v-if="detailHint"
					class="mt-3"
					type="info"
					:title="detailHint"
				/>
				<n-alert
					v-if="detailError"
					class="mt-3"
					type="warning"
					:title="detailError"
				/>
				<div v-if="detailStatus === 'loaded'" class="mt-4">
					<p class="mb-2">
						详情接口已返回 task。API 契约未定义其字段，因此仅显示已知且通过校验的安全元数据。
					</p>
					<n-descriptions v-if="detailFields.length" bordered :column="1">
						<n-descriptions-item
							v-for="field in detailFields"
							:key="field.label"
							:label="field.label"
						>
							{{ field.value }}
						</n-descriptions-item>
					</n-descriptions>
					<n-empty
						v-else
						description="没有可按已知字段和枚举安全展示的详情数据。"
					/>
				</div>
				<n-alert
					v-else-if="detailStatus === 'unavailable' && !detailError"
					class="mt-3"
					type="warning"
					title="详情响应未包含文档约定的 task 字段；未展示响应内容。"
				/>
			</n-card>
		</div>
	</n-card>
</template>
