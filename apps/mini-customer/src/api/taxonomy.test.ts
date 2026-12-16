import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpGet } from '@/http/http'
import { garmentFixture, taxonomyFixture } from '@/test-fixtures'
import { getGarmentTaxonomy, parseGarmentTaxonomy, parseTaxonomySnapshot, taxonomyOptionLabel } from './taxonomy'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpPatch: vi.fn(), httpDelete: vi.fn() }))

beforeEach(() => vi.resetAllMocks())

describe('taxonomy contract', () => {
  it('parses the published option source and exposes stable ids with display labels', async () => {
    vi.mocked(httpGet).mockResolvedValue({ taxonomy: {
      ...taxonomyFixture,
      version: { id: 1, number: 2, published_at: null },
      categories: taxonomyFixture.categories.map(category => ({ ...category, sort_order: 1, status: 'active', subcategories: category.subcategories.map(item => ({ ...item, parent_id: category.id })) })),
      tags: [{ id: 9, code: 'basics', label: '基础款' }],
    } })
    const result = await getGarmentTaxonomy()
    expect(httpGet).toHaveBeenCalledWith('/api/customer/system/taxonomy', undefined, undefined, { hideErrorToast: true })
    expect(result.version).toEqual({ id: 1, number: 2, published_at: null })
    expect(result.categories[0]?.subcategories).toEqual([{ id: 11, code: 'tshirt', label: 'T恤' }])
    expect(taxonomyOptionLabel(result.colors, 2)).toBe('黑色')
    expect(taxonomyOptionLabel(result.colors, null)).toBeNull()
    expect(() => parseGarmentTaxonomy({ ...taxonomyFixture, categories: undefined })).toThrow('衣物分类规则响应格式无效')
    expect(() => parseGarmentTaxonomy({ ...taxonomyFixture, colors: [{ id: 1, code: '', label: '黑色' }] })).toThrow('衣物分类规则响应格式无效')
  })

  it('requires id, code and label triples and aligned lists in garment snapshots', () => {
    const garment = garmentFixture()
    expect(parseTaxonomySnapshot(garment)).toMatchObject({
      category_id: 1,
      category: 'tops',
      category_label: '上衣',
      color_id: 2,
      color_label: '黑色',
      season_ids: [3],
      season_labels: ['春季'],
      occasion_ids: [5],
      occasion_labels: ['日常'],
    })
    expect(() => parseTaxonomySnapshot({ ...garment, category_id: null })).toThrow('衣物分类规则响应格式无效')
    expect(() => parseTaxonomySnapshot({ ...garment, season_labels: ['春季', '冬季'] })).toThrow('衣物分类规则响应格式无效')
    expect(() => parseTaxonomySnapshot({ ...garment, season_ids: [3, 3] })).toThrow('衣物分类规则响应格式无效')
  })
})
