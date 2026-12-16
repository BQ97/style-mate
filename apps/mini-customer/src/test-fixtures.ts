import type { Garment } from '@/api/wardrobe'
import type { StoreProduct } from '@/api/styling'
import type { GarmentTaxonomy } from '@/api/taxonomy'

export const taxonomyFixture: GarmentTaxonomy = {
  version: { id: 1, number: 2, published_at: '2026-12-01T00:00:00Z' },
  categories: [
    { id: 1, code: 'tops', label: '上衣', subcategories: [{ id: 11, code: 'tshirt', label: 'T恤' }] },
    { id: 2, code: 'bottoms', label: '下装', subcategories: [] },
    { id: 3, code: 'outerwear', label: '外套', subcategories: [] },
  ],
  colors: [
    { id: 2, code: 'black', label: '黑色' },
    { id: 4, code: 'blue', label: '蓝色' },
  ],
  patterns: [{ id: 6, code: 'stripe', label: '条纹' }],
  seasons: [
    { id: 3, code: 'spring', label: '春季' },
    { id: 7, code: 'winter', label: '冬季' },
  ],
  occasions: [{ id: 5, code: 'daily', label: '日常' }],
}

export function garmentFixture(overrides: Partial<Garment> = {}): Garment {
  return {
    id: 8,
    customer_id: 1,
    store_id: null,
    image_ref: null,
    category_id: 1,
    category: 'tops',
    category_label: '上衣',
    subcategory_id: null,
    subcategory: null,
    subcategory_label: null,
    color_id: 2,
    color: 'black',
    color_label: '黑色',
    secondary_color_id: null,
    secondary_color: null,
    secondary_color_label: null,
    pattern_id: null,
    pattern: null,
    pattern_label: null,
    gender: null,
    top_role: null,
    season_ids: [3],
    seasons: ['spring'],
    season_labels: ['春季'],
    occasion_ids: [5],
    occasions: ['daily'],
    occasion_labels: ['日常'],
    source: 'manual',
    notes: null,
    ...overrides,
  }
}

export function productFixture(overrides: Partial<StoreProduct> = {}): StoreProduct {
  const garment = garmentFixture()
  return {
    ...garment,
    id: 9,
    store_id: 2,
    customer_id: null,
    source: 'store_product',
    sale_status: 'available',
    price: '12.00',
    ...overrides,
  } as StoreProduct
}
