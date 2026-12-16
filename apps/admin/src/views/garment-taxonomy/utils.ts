import type {
	GarmentTaxonomyCategory,
	GarmentTaxonomyOption,
	GarmentTaxonomyStatus,
	GarmentTaxonomyTagType,
} from '@/api/admin/garmentTaxonomy';

export interface TaxonomyRow {
	id: number;
	code: string;
	label: string;
	parent_id: number | null;
	status: GarmentTaxonomyStatus;
	sort_order: number;
	children?: TaxonomyRow[];
}

export const STATUS_OPTIONS: Array<{ label: string; value: 'active' | 'inactive' }> = [
	{ label: '启用', value: 'active' },
	{ label: '停用', value: 'inactive' },
];

export const TAG_TYPE_OPTIONS: Array<{ label: string; value: GarmentTaxonomyTagType }> = [
	{ label: '颜色', value: 'color' },
	{ label: '图案', value: 'pattern' },
	{ label: '季节', value: 'season' },
	{ label: '场合', value: 'occasion' },
];

const TAG_TYPE_LABELS: Record<GarmentTaxonomyTagType, string> = {
	color: '颜色',
	pattern: '图案',
	season: '季节',
	occasion: '场合',
};

const REFERENCE_RESOURCE_LABELS: Record<string, string> = {
	garments: '衣物',
	outfit_snapshots: '搭配快照',
	ai_tasks: 'AI 任务',
	customer_preferences: '顾客偏好',
	subcategories: '二级分类',
};

export function getTagTypeLabel(type: GarmentTaxonomyTagType): string {
	return TAG_TYPE_LABELS[type];
}

export function getReferenceResourceLabel(resource: string): string {
	return REFERENCE_RESOURCE_LABELS[resource] ?? resource;
}

export function sortTaxonomyOptions<T extends { id: number; sort_order: number }>(items: T[]): T[] {
	return [...items].sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
}

export interface CategoryParentOption {
	label: string;
	value: number;
	disabled: boolean;
}

export function buildCategoryParentOptions(
	categories: GarmentTaxonomyCategory[]
): CategoryParentOption[] {
	return sortTaxonomyOptions(categories).map((category) => ({
		label: `${category.label}（${category.code}）`,
		value: category.id,
		disabled: category.status !== 'active',
	}));
}

export function getChangedParentId(
	parentId: number | null | undefined,
	originalParentId: number | null | undefined
): number | undefined {
	if (parentId == null || parentId === originalParentId) return undefined;
	return parentId;
}

export function buildCategoryRows(categories: GarmentTaxonomyCategory[]): TaxonomyRow[] {
	return sortTaxonomyOptions(categories).map((category) => {
		const { subcategories, ...rest } = category;
		const children = sortTaxonomyOptions(subcategories).map((subcategory) => ({
			...subcategory,
		}));
		return children.length > 0 ? { ...rest, children } : rest;
	});
}

function matchesKeyword(row: GarmentTaxonomyOption, keyword: string): boolean {
	return row.label.toLowerCase().includes(keyword) || row.code.toLowerCase().includes(keyword);
}

export function filterCategoryRows(rows: TaxonomyRow[], keyword: string): TaxonomyRow[] {
	const normalized = keyword.trim().toLowerCase();
	if (!normalized) return rows;
	const result: TaxonomyRow[] = [];
	for (const row of rows) {
		if (matchesKeyword(row, normalized)) {
			result.push(row);
			continue;
		}
		const children = row.children?.filter((child) => matchesKeyword(child, normalized)) ?? [];
		if (children.length > 0) {
			result.push({ ...row, children });
		}
	}
	return result;
}

export function filterTagOptions(
	options: GarmentTaxonomyOption[],
	keyword: string
): GarmentTaxonomyOption[] {
	const normalized = keyword.trim().toLowerCase();
	if (!normalized) return options;
	return options.filter((option) => matchesKeyword(option, normalized));
}

export function moveIds(ids: number[], index: number, offset: -1 | 1): number[] | null {
	const target = index + offset;
	if (index < 0 || target < 0 || target >= ids.length) return null;
	const next = [...ids];
	const current = next[index];
	const neighbor = next[target];
	if (current === undefined || neighbor === undefined) return null;
	next[index] = neighbor;
	next[target] = current;
	return next;
}
