import { adminRequest } from './request';

export type GarmentTaxonomyType =
	| 'category'
	| 'subcategory'
	| 'color'
	| 'pattern'
	| 'season'
	| 'occasion';

export type GarmentTaxonomyCategoryType = 'category' | 'subcategory';
export type GarmentTaxonomyTagType = 'color' | 'pattern' | 'season' | 'occasion';
export type GarmentTaxonomyStatus = 'active' | 'inactive';

export interface GarmentTaxonomyOption {
	id: number;
	code: string;
	label: string;
	parent_id: number | null;
	status: GarmentTaxonomyStatus;
	sort_order: number;
}

export interface GarmentTaxonomyAdminOption extends GarmentTaxonomyOption {
	type: GarmentTaxonomyType;
	created_at?: string | null;
	updated_at?: string | null;
}

export interface GarmentTaxonomyCategory extends GarmentTaxonomyOption {
	subcategories: GarmentTaxonomyOption[];
}

export interface GarmentTaxonomyVersion {
	id: number;
	number: number;
	published_at: string | null;
}

export type GarmentTaxonomyTagGroups = Record<GarmentTaxonomyTagType, GarmentTaxonomyOption[]>;

export interface GarmentTaxonomyCategoriesPayload {
	categories: GarmentTaxonomyCategory[];
	version: GarmentTaxonomyVersion | null;
}

export interface GarmentTaxonomyTagsPayload {
	tags: GarmentTaxonomyTagGroups;
	colors: GarmentTaxonomyOption[];
	patterns: GarmentTaxonomyOption[];
	seasons: GarmentTaxonomyOption[];
	occasions: GarmentTaxonomyOption[];
	version: GarmentTaxonomyVersion | null;
}

export interface GarmentTaxonomyCategoriesResponse extends GarmentTaxonomyCategoriesPayload {
	taxonomy: GarmentTaxonomyCategoriesPayload;
}

export interface GarmentTaxonomyTagsResponse extends GarmentTaxonomyTagsPayload {
	taxonomy: GarmentTaxonomyTagsPayload;
}

export interface GarmentTaxonomyCategoryFormInput {
	code: string;
	label: string;
	parent_id?: number | null;
	status?: GarmentTaxonomyStatus;
	sort_order?: number;
}

export interface GarmentTaxonomyTagFormInput {
	code: string;
	label: string;
	status?: GarmentTaxonomyStatus;
	sort_order?: number;
}

export interface UpdateGarmentTaxonomyOptionInput {
	label?: string;
	parent_id?: number | null;
	status?: GarmentTaxonomyStatus;
	sort_order?: number;
}

export interface ReorderTaxonomyCategoriesInput {
	ids: number[];
	type?: GarmentTaxonomyCategoryType;
	parent_id?: number | null;
}

export interface ReorderTaxonomyTagsInput {
	type: GarmentTaxonomyTagType;
	ids: number[];
}

export interface GarmentTaxonomyReference {
	resource: string;
	count: number;
	sample_ids: number[];
}

export interface GarmentTaxonomyReferencesResponse {
	option: GarmentTaxonomyAdminOption;
	references: GarmentTaxonomyReference[];
	count: number;
}

export function getTaxonomyCategories(): Promise<GarmentTaxonomyCategoriesResponse> {
	return adminRequest({ url: 'garment-taxonomy/categories', method: 'GET' });
}

export function getTaxonomyTags(): Promise<GarmentTaxonomyTagsResponse> {
	return adminRequest({ url: 'garment-taxonomy/tags', method: 'GET' });
}

export function createTaxonomyCategory(
	data: GarmentTaxonomyCategoryFormInput
): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({ url: 'garment-taxonomy/categories', method: 'POST', data });
}

export function createTaxonomyTag(
	type: GarmentTaxonomyTagType,
	data: GarmentTaxonomyTagFormInput
): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({
		url: 'garment-taxonomy/tags',
		method: 'POST',
		data: { ...data, type },
	});
}

export function updateTaxonomyCategory(
	id: number,
	data: UpdateGarmentTaxonomyOptionInput
): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({ url: `garment-taxonomy/categories/${id}`, method: 'PATCH', data });
}

export function updateTaxonomyTag(
	id: number,
	data: UpdateGarmentTaxonomyOptionInput
): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({ url: `garment-taxonomy/tags/${id}`, method: 'PATCH', data });
}

export function deleteTaxonomyCategory(
	id: number
): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({ url: `garment-taxonomy/categories/${id}`, method: 'DELETE' });
}

export function deleteTaxonomyTag(id: number): Promise<{ option: GarmentTaxonomyAdminOption }> {
	return adminRequest({ url: `garment-taxonomy/tags/${id}`, method: 'DELETE' });
}

export function reorderTaxonomyCategories(
	data: ReorderTaxonomyCategoriesInput
): Promise<{ categories: GarmentTaxonomyCategory[] }> {
	return adminRequest({ url: 'garment-taxonomy/categories/reorder', method: 'PATCH', data });
}

export function reorderTaxonomyTags(
	data: ReorderTaxonomyTagsInput
): Promise<{ tags: GarmentTaxonomyTagGroups }> {
	return adminRequest({ url: 'garment-taxonomy/tags/reorder', method: 'PATCH', data });
}

export function getTaxonomyCategoryReferences(
	id: number
): Promise<GarmentTaxonomyReferencesResponse> {
	return adminRequest({
		url: `garment-taxonomy/categories/${id}/references`,
		method: 'GET',
	});
}

export function getTaxonomyTagReferences(id: number): Promise<GarmentTaxonomyReferencesResponse> {
	return adminRequest({ url: `garment-taxonomy/tags/${id}/references`, method: 'GET' });
}
