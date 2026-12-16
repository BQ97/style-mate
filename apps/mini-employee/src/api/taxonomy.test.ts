import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getGarmentTaxonomy, parseGarmentTaxonomy, taxonomyOptionLabel } from './taxonomy'

const httpMocks = vi.hoisted(() => ({
  httpGet: vi.fn(),
}))

vi.mock('@/http/http', () => httpMocks)

const taxonomyFixture = {
  version: {
    id: 3,
    number: 5,
    published_at: '2026-12-01 10:00:00',
  },
  categories: [
    {
      id: 1,
      code: 'tops',
      label: '上装',
      sort_order: 1,
      status: 'active',
      parent_id: null,
      subcategories: [
        {
          id: 11,
          code: 'shirt',
          label: '衬衫',
          sort_order: 1,
          status: 'active',
          parent_id: 1,
        },
      ],
    },
  ],
  colors: [
    { id: 5, code: 'blue', label: '蓝色', sort_order: 1, status: 'active', parent_id: null },
  ],
  patterns: [
    { id: 21, code: 'plain', label: '纯色', sort_order: 1, status: 'active', parent_id: null },
  ],
  seasons: [
    { id: 31, code: 'spring', label: '春季', sort_order: 1, status: 'active', parent_id: null },
  ],
  occasions: [
    { id: 41, code: 'daily', label: '日常', sort_order: 1, status: 'active', parent_id: null },
  ],
  tags: {
    color: [],
    pattern: [],
    season: [],
    occasion: [],
  },
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('parseGarmentTaxonomy', () => {
  it('keeps only the stable ids, codes and labels used by staff pages', () => {
    expect(parseGarmentTaxonomy(taxonomyFixture)).toEqual({
      version: { id: 3, number: 5, published_at: '2026-12-01 10:00:00' },
      categories: [
        {
          id: 1,
          code: 'tops',
          label: '上装',
          subcategories: [{ id: 11, code: 'shirt', label: '衬衫' }],
        },
      ],
      colors: [{ id: 5, code: 'blue', label: '蓝色' }],
      patterns: [{ id: 21, code: 'plain', label: '纯色' }],
      seasons: [{ id: 31, code: 'spring', label: '春季' }],
      occasions: [{ id: 41, code: 'daily', label: '日常' }],
    })
  })

  it('accepts an unpublished taxonomy without a version', () => {
    expect(parseGarmentTaxonomy({
      version: null,
      categories: [],
      colors: [],
      patterns: [],
      seasons: [],
      occasions: [],
    }).version).toBeNull()
  })

  it('rejects malformed ids, labels and category children', () => {
    expect(() => parseGarmentTaxonomy(null)).toThrow('衣物分类规则响应格式无效')
    expect(() => parseGarmentTaxonomy({
      ...taxonomyFixture,
      colors: [{ id: 5, code: 'blue', label: ' ' }],
    })).toThrow('衣物分类规则响应格式无效')
    expect(() => parseGarmentTaxonomy({
      ...taxonomyFixture,
      categories: [{ id: 1, code: 'tops', label: '上装', subcategories: null }],
    })).toThrow('衣物分类规则响应格式无效')
    expect(() => parseGarmentTaxonomy({
      ...taxonomyFixture,
      version: { id: 3, number: 5, published_at: 123 },
    })).toThrow('衣物分类规则响应格式无效')
  })
})

describe('getGarmentTaxonomy', () => {
  it('loads the employee system taxonomy endpoint and validates its payload', async () => {
    httpMocks.httpGet.mockResolvedValue({ taxonomy: taxonomyFixture })
    await expect(getGarmentTaxonomy()).resolves.toMatchObject({
      categories: [{ id: 1, code: 'tops', label: '上装' }],
    })
    expect(httpMocks.httpGet).toHaveBeenCalledWith('/employee/system/taxonomy')
  })
})

describe('taxonomyOptionLabel', () => {
  it('resolves labels from option ids and omits empty ids', () => {
    const options = [{ id: 5, code: 'blue', label: '蓝色' }]
    expect(taxonomyOptionLabel(options, 5)).toBe('蓝色')
    expect(taxonomyOptionLabel(options, 6)).toBeNull()
    expect(taxonomyOptionLabel(options, null)).toBeNull()
  })
})
