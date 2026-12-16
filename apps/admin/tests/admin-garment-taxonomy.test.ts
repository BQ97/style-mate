import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
	buildCategoryRows,
	buildCategoryParentOptions,
	filterCategoryRows,
	filterTagOptions,
	getChangedParentId,
	moveIds,
} from '../src/views/garment-taxonomy/utils';
import type {
	GarmentTaxonomyCategory,
	GarmentTaxonomyOption,
} from '../src/api/admin/garmentTaxonomy';

const requestMock = vi.fn();
vi.mock('@/utils/http/axios', () => ({ http: { request: requestMock } }));

const categories: GarmentTaxonomyCategory[] = [
	{
		id: 2,
		code: 'bottoms',
		label: '下装',
		parent_id: null,
		status: 'active',
		sort_order: 2,
		subcategories: [
			{
				id: 21,
				code: 'pants',
				label: '长裤',
				parent_id: 2,
				status: 'active',
				sort_order: 2,
			},
			{
				id: 20,
				code: 'shorts',
				label: '短裤',
				parent_id: 2,
				status: 'inactive',
				sort_order: 1,
			},
		],
	},
	{
		id: 1,
		code: 'tops',
		label: '上装',
		parent_id: null,
		status: 'active',
		sort_order: 1,
		subcategories: [],
	},
];

const tags: GarmentTaxonomyOption[] = [
	{
		id: 4,
		code: 'winter',
		label: '冬季',
		parent_id: null,
		status: 'active',
		sort_order: 2,
	},
	{
		id: 3,
		code: 'summer',
		label: '夏季',
		parent_id: null,
		status: 'active',
		sort_order: 1,
	},
];

describe('garment taxonomy page helpers', () => {
	it('builds categories with sorted top-level rows and children', () => {
		const rows = buildCategoryRows(categories);
		expect(rows.map((row) => row.id)).toEqual([1, 2]);
		expect(rows[1]?.children?.map((row) => row.id)).toEqual([20, 21]);
	});

	it('disables inactive parent options and only reports changed parent ids', () => {
		const options = buildCategoryParentOptions(categories);
		expect(options.map((option) => option.value)).toEqual([1, 2]);
		expect(options.every((option) => !option.disabled)).toBe(true);
		expect(
			buildCategoryParentOptions([{ ...categories[1]!, status: 'inactive' }])[0]?.disabled
		).toBe(true);
		expect(
			buildCategoryParentOptions([{ ...categories[1]!, status: 'inactive' }])[0]?.label
		).toBe('上装（tops）');

		expect(getChangedParentId(2, 2)).toBeUndefined();
		expect(getChangedParentId(1, 2)).toBe(1);
		expect(getChangedParentId(null, 2)).toBeUndefined();
		expect(getChangedParentId(2, null)).toBe(2);
	});

	it('filters category rows by the parent or by matching children', () => {
		const rows = buildCategoryRows(categories);
		expect(filterCategoryRows(rows, 'TOPS').map((row) => row.id)).toEqual([1]);
		const filtered = filterCategoryRows(rows, '短裤');
		expect(filtered.map((row) => row.id)).toEqual([2]);
		expect(filtered[0]?.children?.map((row) => row.id)).toEqual([20]);
		expect(filterCategoryRows(rows, '  missing  ')).toEqual([]);
	});

	it('filters tags and moves items without crossing group boundaries', () => {
		expect(filterTagOptions(tags, '冬')).toEqual([tags[0]]);
		expect(filterTagOptions(tags, '')).toEqual(tags);
		expect(moveIds([1, 2, 3], 1, -1)).toEqual([2, 1, 3]);
		expect(moveIds([1, 2, 3], 2, 1)).toBeNull();
		expect(moveIds([1, 2, 3], 0, -1)).toBeNull();
	});
});

describe('garment taxonomy admin API', () => {
	beforeEach(() => requestMock.mockReset());

	it('loads categories and tags from the admin taxonomy endpoints', async () => {
		requestMock.mockResolvedValue({});
		const { getTaxonomyCategories, getTaxonomyTags } =
			await import('../src/api/admin/garmentTaxonomy');

		await getTaxonomyCategories();
		await getTaxonomyTags();

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{ url: 'garment-taxonomy/categories', method: 'GET' },
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{ url: 'garment-taxonomy/tags', method: 'GET' },
			{ joinTime: false }
		);
	});

	it('creates and updates category and tag options', async () => {
		requestMock.mockResolvedValue({});
		const {
			createTaxonomyCategory,
			createTaxonomyTag,
			updateTaxonomyCategory,
			updateTaxonomyTag,
		} = await import('../src/api/admin/garmentTaxonomy');

		await createTaxonomyCategory({ code: 'tops', label: '上装', status: 'active' });
		await createTaxonomyTag('color', { code: 'red', label: '红色' });
		await updateTaxonomyCategory(7, { label: '上衣', sort_order: 3 });
		await updateTaxonomyTag(9, { status: 'inactive' });

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'garment-taxonomy/categories',
				method: 'POST',
				data: { code: 'tops', label: '上装', status: 'active' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{
				url: 'garment-taxonomy/tags',
				method: 'POST',
				data: { code: 'red', label: '红色', type: 'color' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			3,
			{
				url: 'garment-taxonomy/categories/7',
				method: 'PATCH',
				data: { label: '上衣', sort_order: 3 },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			4,
			{
				url: 'garment-taxonomy/tags/9',
				method: 'PATCH',
				data: { status: 'inactive' },
			},
			{ joinTime: false }
		);
	});

	it('reorders groups, checks references and deletes options', async () => {
		requestMock.mockResolvedValue({});
		const {
			deleteTaxonomyCategory,
			deleteTaxonomyTag,
			getTaxonomyCategoryReferences,
			getTaxonomyTagReferences,
			reorderTaxonomyCategories,
			reorderTaxonomyTags,
		} = await import('../src/api/admin/garmentTaxonomy');

		await reorderTaxonomyCategories({ type: 'subcategory', parent_id: 3, ids: [5, 4] });
		await reorderTaxonomyTags({ type: 'season', ids: [3, 4] });
		await getTaxonomyCategoryReferences(7);
		await getTaxonomyTagReferences(9);
		await deleteTaxonomyCategory(7);
		await deleteTaxonomyTag(9);

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'garment-taxonomy/categories/reorder',
				method: 'PATCH',
				data: { type: 'subcategory', parent_id: 3, ids: [5, 4] },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{
				url: 'garment-taxonomy/tags/reorder',
				method: 'PATCH',
				data: { type: 'season', ids: [3, 4] },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			3,
			{ url: 'garment-taxonomy/categories/7/references', method: 'GET' },
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			4,
			{ url: 'garment-taxonomy/tags/9/references', method: 'GET' },
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			5,
			{ url: 'garment-taxonomy/categories/7', method: 'DELETE' },
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			6,
			{ url: 'garment-taxonomy/tags/9', method: 'DELETE' },
			{ joinTime: false }
		);
	});
});
