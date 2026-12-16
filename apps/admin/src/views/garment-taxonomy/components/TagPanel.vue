<script lang="ts" setup>
import { computed, h, onMounted, ref, shallowRef, watch } from 'vue';
import { NTag, useDialog, useMessage } from 'naive-ui';
import type { FormSchema } from '@/components/Form';
import { DialogForm, type DialogFormRef } from '@/components/DialogForm';
import {
	BasicTable,
	TableAction,
	type ActionItem,
	type BasicColumn,
	type TableActionType,
} from '@/components/Table';
import type { ITableActions } from '/#/utils';
import {
	createTaxonomyTag,
	deleteTaxonomyTag,
	getTaxonomyTagReferences,
	getTaxonomyTags,
	reorderTaxonomyTags,
	updateTaxonomyTag,
	type GarmentTaxonomyOption,
	type GarmentTaxonomyStatus,
	type GarmentTaxonomyTagGroups,
	type GarmentTaxonomyTagType,
	type UpdateGarmentTaxonomyOptionInput,
} from '@/api/admin/garmentTaxonomy';
import {
	STATUS_OPTIONS,
	TAG_TYPE_OPTIONS,
	filterTagOptions,
	getReferenceResourceLabel,
	getTagTypeLabel,
	moveIds,
	sortTaxonomyOptions,
} from '../utils';

interface TagFormValues {
	code?: string;
	label?: string;
	status?: GarmentTaxonomyStatus;
	sort_order?: number | null;
}

function emptyTagGroups(): GarmentTaxonomyTagGroups {
	return { color: [], pattern: [], season: [], occasion: [] };
}

const dialog = useDialog();
const message = useMessage();
const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const loading = shallowRef(false);
const listError = shallowRef('');
const tagGroups = shallowRef<GarmentTaxonomyTagGroups>(emptyTagGroups());
const activeType = ref<GarmentTaxonomyTagType>('color');
const keyword = ref('');

const typeLabel = computed(() => getTagTypeLabel(activeType.value));
const options = computed(() => sortTaxonomyOptions(tagGroups.value[activeType.value] ?? []));

const rowKey = (row: Recordable) => String(row.id);

function tagSchemas(isEdit: boolean): FormSchema[] {
	const schemas: FormSchema[] = [];
	if (!isEdit) {
		schemas.push({
			field: 'code',
			label: '标签编码',
			component: 'NInput',
			componentProps: {
				placeholder: '小写字母、数字或下划线，以字母开头',
				maxlength: 100,
			},
			rules: [
				{ required: true, message: '请输入标签编码', trigger: ['input', 'blur'] },
				{
					pattern: /^[a-z][a-z0-9_]*$/,
					message: '编码只能使用小写字母、数字和下划线，并以字母开头',
					trigger: ['input', 'blur'],
				},
			],
		});
	}
	schemas.push(
		{
			field: 'label',
			label: '标签名称',
			component: 'NInput',
			componentProps: { placeholder: '请输入标签名称', maxlength: 120 },
			rules: [
				{ required: true, message: '请输入标签名称', trigger: ['input', 'blur'] },
				{
					validator: (_rule: unknown, value: string) => Boolean(value?.trim()),
					message: '标签名称不能为空',
					trigger: ['input', 'blur'],
				},
			],
		},
		{
			field: 'status',
			label: '状态',
			component: 'NSelect',
			componentProps: { options: STATUS_OPTIONS, placeholder: '请选择状态' },
			defaultValue: 'active',
			rules: [{ required: true, message: '请选择状态', trigger: ['change', 'blur'] }],
		},
		{
			field: 'sort_order',
			label: '排序',
			component: 'NInputNumber',
			componentProps: {
				min: 0,
				precision: 0,
				placeholder: isEdit ? '留空则保持当前排序' : '留空则自动排在末尾',
			},
		}
	);
	return schemas;
}

function openTagForm(row?: GarmentTaxonomyOption) {
	const type = activeType.value;
	const label = typeLabel.value;
	const editingId = row?.id;
	formRef.value?.openModal({
		title: row ? `编辑${label}（${row.code}）` : `新增${label}`,
		param: row
			? { label: row.label, status: row.status, sort_order: row.sort_order }
			: { status: 'active' },
		formConfig: () => ({
			schemas: tagSchemas(editingId != null),
			labelWidth: 100,
			gridProps: { cols: 2 },
		}),
		submitApi: (values: TagFormValues) => {
			const name = (values.label ?? '').trim();
			const data: UpdateGarmentTaxonomyOptionInput = {
				label: name,
				...(values.status ? { status: values.status } : {}),
				...(typeof values.sort_order === 'number' ? { sort_order: values.sort_order } : {}),
			};
			if (editingId != null) {
				return updateTaxonomyTag(editingId, data);
			}
			return createTaxonomyTag(type, {
				code: (values.code ?? '').trim(),
				label: name,
				...(values.status ? { status: values.status } : {}),
				...(typeof values.sort_order === 'number' ? { sort_order: values.sort_order } : {}),
			});
		},
	});
}

async function loadTags() {
	loading.value = true;
	listError.value = '';
	try {
		const result = await getTaxonomyTags();
		tagGroups.value = { ...emptyTagGroups(), ...result.tags };
		table.reloadTable();
	} catch {
		listError.value = '标签列表加载失败，请稍后重试。';
	} finally {
		loading.value = false;
	}
}

function canMove(row: GarmentTaxonomyOption, offset: -1 | 1): boolean {
	if (keyword.value.trim()) return false;
	const ids = options.value.map((item) => item.id);
	const index = ids.indexOf(row.id);
	return index >= 0 && index + offset >= 0 && index + offset < ids.length;
}

async function moveTag(row: GarmentTaxonomyOption, offset: -1 | 1) {
	const ids = options.value.map((item) => item.id);
	const nextIds = moveIds(ids, ids.indexOf(row.id), offset);
	if (!nextIds) return;
	await reorderTaxonomyTags({ type: activeType.value, ids: nextIds });
	message.success('标签排序已调整');
	await loadTags();
}

function confirmStatus(row: GarmentTaxonomyOption) {
	const nextStatus: GarmentTaxonomyStatus = row.status === 'active' ? 'inactive' : 'active';
	const actionText = nextStatus === 'inactive' ? '停用' : '启用';
	dialog.warning({
		title: `${actionText}${typeLabel.value}`,
		content: `确认${actionText}“${row.label}”吗？`,
		positiveText: '确认',
		negativeText: '取消',
		onPositiveClick: async () => {
			await updateTaxonomyTag(row.id, { status: nextStatus });
			message.success(`已${actionText}`);
			await loadTags();
		},
	});
}

function showReferences(
	row: GarmentTaxonomyOption,
	references: Array<{ resource: string; count: number; sample_ids: number[] }>,
	total: number
) {
	dialog.warning({
		title: '无法删除标签',
		content: () =>
			h('div', { class: 'flex flex-col gap-1' }, [
				h('p', `“${row.label}”仍被以下业务数据引用，不能删除：`),
				...references.map((reference) =>
					h(
						'p',
						`${getReferenceResourceLabel(reference.resource)}：${reference.count} 条${
							reference.sample_ids.length > 0
								? `（示例 ID：${reference.sample_ids.join('、')}）`
								: ''
						}`
					)
				),
				...(references.length === 0 ? [h('p', `引用总数：${total} 条`)] : []),
			]),
		positiveText: '知道了',
	});
}

async function confirmDelete(row: GarmentTaxonomyOption) {
	let result;
	try {
		result = await getTaxonomyTagReferences(row.id);
	} catch {
		return;
	}
	const referenced = result.references.filter((reference) => reference.count > 0);
	if (result.count > 0 || referenced.length > 0) {
		showReferences(row, referenced, result.count);
		return;
	}

	dialog.warning({
		title: '删除标签',
		content: `确认删除“${row.label}”吗？删除后不可恢复。`,
		positiveText: '删除',
		negativeText: '取消',
		onPositiveClick: async () => {
			await deleteTaxonomyTag(row.id);
			message.success('标签已删除');
			await loadTags();
		},
	});
}

function rowActions(row: GarmentTaxonomyOption): ActionItem[] {
	return [
		{ label: '编辑', onClick: () => openTagForm(row) },
		{
			label: '上移',
			disabled: !canMove(row, -1),
			onClick: () => void moveTag(row, -1),
		},
		{
			label: '下移',
			disabled: !canMove(row, 1),
			onClick: () => void moveTag(row, 1),
		},
		{
			label: row.status === 'active' ? '停用' : '启用',
			onClick: () => confirmStatus(row),
		},
		{ label: '删除', type: 'error', onClick: () => void confirmDelete(row) },
	];
}

const columns: BasicColumn<GarmentTaxonomyOption>[] = [
	{ title: '标签名称', key: 'label', width: 240 },
	{ title: '编码', key: 'code', width: 180 },
	{ title: 'ID', key: 'id', width: 90 },
	{ title: '排序', key: 'sort_order', width: 90 },
	{
		title: '状态',
		key: 'status',
		width: 100,
		render: (row) =>
			h(
				NTag,
				{
					size: 'small',
					type: row.status === 'active' ? 'success' : 'default',
					bordered: false,
				},
				{ default: () => (row.status === 'active' ? '启用' : '停用') }
			),
	},
];
const actionColumn: BasicColumn<GarmentTaxonomyOption> = {
	title: '操作',
	key: 'action',
	width: 290,
	fixed: 'right',
	render: (row) => h(TableAction, { style: 'text', actions: rowActions(row) }),
};
const table: ITableActions<GarmentTaxonomyOption> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable() {
		const rows = filterTagOptions(options.value, keyword.value);
		return {
			data: rows,
			total: rows.length,
			current_page: 1,
			per_page: rows.length || 10,
			last_page: 1,
		};
	},
};
const scrollX = computed(
	() =>
		columns.reduce((sum, column) => sum + Number(column.width || 0), 0) +
		Number(actionColumn.width)
);

watch([activeType, keyword], () => {
	table.reloadTable();
});

onMounted(() => {
	void loadTags();
});
</script>

<template>
	<div class="flex flex-col gap-4">
		<n-tabs v-model:value="activeType" type="line">
			<n-tab v-for="option in TAG_TYPE_OPTIONS" :key="option.value" :name="option.value">
				{{ option.label }}（{{ tagGroups[option.value].length }}）
			</n-tab>
		</n-tabs>
		<n-alert v-if="listError" type="error" :title="listError" />
		<div class="flex flex-wrap items-center gap-3">
			<n-input
				v-model:value="keyword"
				class="w-64"
				placeholder="按名称或编码筛选"
				clearable
			/>
			<n-text v-if="keyword.trim()" depth="3" class="text-xs">
				清除筛选后可调整标签排序
			</n-text>
		</div>
		<n-spin :show="loading">
			<BasicTable
				ref="tableRef"
				:columns="table.columns"
				:action-column="table.actionColumn"
				:request="table.loadDataTable"
				:pagination="false"
				:row-key="rowKey"
				:scroll-x="scrollX"
			>
				<template #toolbar>
					<div class="flex items-center gap-2">
						<n-button :loading="loading" @click="loadTags">刷新</n-button>
						<n-button type="primary" @click="openTagForm()">
							新增{{ typeLabel }}
						</n-button>
					</div>
				</template>
			</BasicTable>
		</n-spin>
		<DialogForm ref="formRef" @success="loadTags" />
	</div>
</template>
