<script lang="ts" setup>
import { computed, h, shallowRef } from 'vue';
import { NTag, useDialog, useMessage } from 'naive-ui';
import { BasicForm, useForm, type FormSchema } from '@/components/Form';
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
	createTaxonomyCategory,
	deleteTaxonomyCategory,
	getTaxonomyCategories,
	getTaxonomyCategoryReferences,
	reorderTaxonomyCategories,
	updateTaxonomyCategory,
	type GarmentTaxonomyCategory,
	type GarmentTaxonomyStatus,
	type UpdateGarmentTaxonomyOptionInput,
} from '@/api/admin/garmentTaxonomy';
import {
	STATUS_OPTIONS,
	buildCategoryRows,
	buildCategoryParentOptions,
	filterCategoryRows,
	getChangedParentId,
	getReferenceResourceLabel,
	moveIds,
	sortTaxonomyOptions,
	type TaxonomyRow,
} from '../utils';

interface CategoryFormValues {
	code?: string;
	label?: string;
	parent_id?: number | null;
	status?: GarmentTaxonomyStatus;
	sort_order?: number | null;
}

const dialog = useDialog();
const message = useMessage();
const tableRef = shallowRef<TableActionType | null>(null);
const formRef = shallowRef<DialogFormRef | null>(null);
const listError = shallowRef('');
const categories = shallowRef<GarmentTaxonomyCategory[]>([]);

const searchSchemas: FormSchema[] = [
	{
		field: 'keyword',
		label: '分类名称/编码',
		component: 'NInput',
		componentProps: { placeholder: '请输入分类名称或编码', clearable: true },
	},
];
const [registerSearch, { getFieldsValue }] = useForm({
	schemas: searchSchemas,
	gridProps: { cols: 4 },
	labelWidth: 110,
});

const rowKey = (row: Recordable) => String(row.id);

function parentOptions() {
	return buildCategoryParentOptions(categories.value);
}

function categorySchemas(isEdit: boolean, isSubcategory: boolean): FormSchema[] {
	const schemas: FormSchema[] = [];
	if (isSubcategory) {
		schemas.push({
			field: 'parent_id',
			label: '父级分类',
			component: 'NSelect',
			componentProps: {
				options: parentOptions(),
				placeholder: '请选择父级分类',
				filterable: true,
			},
			rules: [
				{
					required: true,
					type: 'number',
					message: '请选择父级分类',
					trigger: ['change', 'blur'],
				},
			],
		});
	}
	if (!isEdit) {
		schemas.push({
			field: 'code',
			label: '分类编码',
			component: 'NInput',
			componentProps: {
				placeholder: '小写字母、数字或下划线，以字母开头',
				maxlength: 100,
			},
			rules: [
				{ required: true, message: '请输入分类编码', trigger: ['input', 'blur'] },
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
			label: '分类名称',
			component: 'NInput',
			componentProps: { placeholder: '请输入分类名称', maxlength: 120 },
			rules: [
				{ required: true, message: '请输入分类名称', trigger: ['input', 'blur'] },
				{
					validator: (_rule: unknown, value: string) => Boolean(value?.trim()),
					message: '分类名称不能为空',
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

function openCategoryForm(row?: TaxonomyRow, parent?: TaxonomyRow) {
	const editingId = row?.id;
	const isSubcategory = Boolean(parent) || row?.parent_id != null;
	const title = row
		? `编辑${isSubcategory ? '二级分类' : '分类'}（${row.code}）`
		: parent
			? `新增“${parent.label}”的二级分类`
			: '新增分类';
	const param = row
		? {
				label: row.label,
				status: row.status,
				sort_order: row.sort_order,
				...(isSubcategory ? { parent_id: row.parent_id } : {}),
			}
		: parent
			? { parent_id: parent.id, status: 'active' }
			: { status: 'active' };

	formRef.value?.openModal({
		title,
		param,
		formConfig: () => ({
			schemas: categorySchemas(editingId != null, isSubcategory),
			labelWidth: 100,
			gridProps: { cols: 2 },
		}),
		submitApi: (values: CategoryFormValues) => {
			const label = (values.label ?? '').trim();
			const data: UpdateGarmentTaxonomyOptionInput = {
				label,
				...(values.status ? { status: values.status } : {}),
				...(typeof values.sort_order === 'number' ? { sort_order: values.sort_order } : {}),
			};
			if (editingId != null) {
				if (isSubcategory) {
					const parentId = getChangedParentId(values.parent_id, row?.parent_id);
					if (parentId != null) {
						data.parent_id = parentId;
					}
				}
				return updateTaxonomyCategory(editingId, data);
			}

			const parentId = values.parent_id ?? parent?.id;
			return createTaxonomyCategory({
				code: (values.code ?? '').trim(),
				label,
				...(values.status ? { status: values.status } : {}),
				...(typeof values.sort_order === 'number' ? { sort_order: values.sort_order } : {}),
				...(isSubcategory && parentId != null ? { parent_id: parentId } : {}),
			});
		},
	});
}

function getSiblingIds(row: TaxonomyRow): number[] {
	if (row.parent_id == null) {
		return sortTaxonomyOptions(categories.value).map((category) => category.id);
	}
	const parent = categories.value.find((category) => category.id === row.parent_id);
	return sortTaxonomyOptions(parent?.subcategories ?? []).map((item) => item.id);
}

function canMove(row: TaxonomyRow, offset: -1 | 1): boolean {
	const ids = getSiblingIds(row);
	const index = ids.indexOf(row.id);
	return index >= 0 && index + offset >= 0 && index + offset < ids.length;
}

async function moveCategory(row: TaxonomyRow, offset: -1 | 1) {
	const ids = getSiblingIds(row);
	const nextIds = moveIds(ids, ids.indexOf(row.id), offset);
	if (!nextIds) return;
	const parentId = row.parent_id;
	if (parentId == null) {
		await reorderTaxonomyCategories({ type: 'category', ids: nextIds });
	} else {
		await reorderTaxonomyCategories({
			type: 'subcategory',
			parent_id: parentId,
			ids: nextIds,
		});
	}
	message.success('分类排序已调整');
	table.reloadTable();
}

function confirmStatus(row: TaxonomyRow) {
	const nextStatus: GarmentTaxonomyStatus = row.status === 'active' ? 'inactive' : 'active';
	const actionText = nextStatus === 'inactive' ? '停用' : '启用';
	dialog.warning({
		title: `${actionText}${row.parent_id == null ? '分类' : '二级分类'}`,
		content: `确认${actionText}“${row.label}”吗？`,
		positiveText: '确认',
		negativeText: '取消',
		onPositiveClick: async () => {
			await updateTaxonomyCategory(row.id, { status: nextStatus });
			message.success(`已${actionText}`);
			table.reloadTable();
		},
	});
}

function showReferences(
	row: TaxonomyRow,
	references: Array<{ resource: string; count: number; sample_ids: number[] }>
) {
	dialog.warning({
		title: '无法删除分类',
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
			]),
		positiveText: '知道了',
	});
}

async function confirmDelete(row: TaxonomyRow) {
	if (row.parent_id == null) {
		const category = categories.value.find((item) => item.id === row.id);
		const childCount = category?.subcategories.length ?? 0;
		if (childCount > 0) {
			dialog.warning({
				title: '无法删除分类',
				content: `“${row.label}”下还有 ${childCount} 个二级分类，请先删除二级分类。`,
				positiveText: '知道了',
			});
			return;
		}
	}

	let result;
	try {
		result = await getTaxonomyCategoryReferences(row.id);
	} catch {
		return;
	}
	const referenced = result.references.filter((reference) => reference.count > 0);
	if (result.count > 0 || referenced.length > 0) {
		showReferences(row, referenced);
		return;
	}

	dialog.warning({
		title: '删除分类',
		content: `确认删除“${row.label}”吗？删除后不可恢复。`,
		positiveText: '删除',
		negativeText: '取消',
		onPositiveClick: async () => {
			await deleteTaxonomyCategory(row.id);
			message.success('分类已删除');
			table.reloadTable();
		},
	});
}

function rowActions(row: TaxonomyRow): ActionItem[] {
	const isTopLevel = row.parent_id == null;
	const actions: ActionItem[] = [{ label: '编辑', onClick: () => openCategoryForm(row) }];
	if (isTopLevel && row.status === 'active') {
		actions.push({ label: '新增二级', onClick: () => openCategoryForm(undefined, row) });
	}
	actions.push(
		{
			label: '上移',
			disabled: !canMove(row, -1),
			onClick: () => void moveCategory(row, -1),
		},
		{
			label: '下移',
			disabled: !canMove(row, 1),
			onClick: () => void moveCategory(row, 1),
		},
		{
			label: row.status === 'active' ? '停用' : '启用',
			onClick: () => confirmStatus(row),
		},
		{ label: '删除', type: 'error', onClick: () => void confirmDelete(row) }
	);
	return actions;
}

const columns: BasicColumn<TaxonomyRow>[] = [
	{ title: '分类名称', key: 'label', width: 240 },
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
const actionColumn: BasicColumn<TaxonomyRow> = {
	title: '操作',
	key: 'action',
	width: 340,
	fixed: 'right',
	render: (row) => h(TableAction, { style: 'text', actions: rowActions(row) }),
};
const table: ITableActions<TaxonomyRow> = {
	columns,
	actionColumn,
	reloadTable: () => {
		void tableRef.value?.reload({ current_page: 1 });
	},
	async loadDataTable() {
		listError.value = '';
		const result = await getTaxonomyCategories();
		categories.value = result.categories;
		const keyword = String(getFieldsValue()?.keyword ?? '').trim();
		const rows = filterCategoryRows(buildCategoryRows(result.categories), keyword);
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
</script>

<template>
	<div class="flex flex-col gap-4">
		<BasicForm
			@register="registerSearch"
			@submit="table.reloadTable"
			@reset="table.reloadTable"
		/>
		<n-alert v-if="listError" type="error" :title="listError" />
		<BasicTable
			ref="tableRef"
			:columns="table.columns"
			:action-column="table.actionColumn"
			:request="table.loadDataTable"
			:pagination="false"
			:row-key="rowKey"
			:scroll-x="scrollX"
			@fetch-error="listError = '分类列表加载失败，请稍后重试。'"
		>
			<template #toolbar>
				<n-button type="primary" @click="openCategoryForm()">新增分类</n-button>
			</template>
		</BasicTable>
		<DialogForm ref="formRef" @success="table.reloadTable" />
	</div>
</template>
