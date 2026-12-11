import { describe, expect, it } from 'vitest'
import type { Garment } from '@/api/outfit'
import { areGarmentsEligibleForOutfit, parseOutfitPlanResult } from '@/api/outfit'

function garment(overrides: Partial<Garment> = {}): Garment {
  return {
    id: 1,
    store_id: 7,
    customer_id: null,
    image_ref: null,
    category: 'tops',
    subcategory: null,
    color: 'blue',
    secondary_color: null,
    source: 'manual',
    sale_status: null,
    price: null,
    ...overrides,
  }
}

describe('parseOutfitPlanResult', () => {
  it('accepts a real plan shape and orders items by their server position', () => {
    expect(parseOutfitPlanResult({
      description: '适合通勤的搭配',
      items: [
        { garment_id: 18, position: 2, reason: '适合当前场合' },
        { garment_id: 12, position: 1, reason: '颜色协调' },
      ],
    })).toEqual({
      description: '适合通勤的搭配',
      items: [
        { garment_id: 12, position: 1, reason: '颜色协调' },
        { garment_id: 18, position: 2, reason: '适合当前场合' },
      ],
    })
  })

  describe('areGarmentsEligibleForOutfit', () => {
    it('only accepts current-store garments that match the selected source', () => {
      expect(areGarmentsEligibleForOutfit([garment()], 'store_wardrobe', 7)).toBe(true)
      expect(areGarmentsEligibleForOutfit([
        garment({ source: 'store_product', sale_status: 'available' }),
      ], 'store_products', 7)).toBe(true)
      expect(areGarmentsEligibleForOutfit([
        garment({ source: 'store_product', sale_status: 'unavailable' }),
      ], 'mixed', 7)).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ store_id: 8 })], 'mixed', 7)).toBe(false)
    })
  })

  it('rejects empty or malformed results instead of showing a fabricated plan', () => {
    expect(parseOutfitPlanResult(null)).toBeNull()
    expect(parseOutfitPlanResult({ description: '空方案', items: [] })).toBeNull()
    expect(parseOutfitPlanResult({
      description: '无效衣物',
      items: [{ garment_id: 0, position: 1, reason: '不应展示' }],
    })).toBeNull()
  })

  it('rejects duplicate garment IDs or ordering positions', () => {
    expect(parseOutfitPlanResult({
      description: '重复衣物',
      items: [
        { garment_id: 2, position: 0, reason: '一' },
        { garment_id: 2, position: 1, reason: '二' },
      ],
    })).toBeNull()
    expect(parseOutfitPlanResult({
      description: '重复顺序',
      items: [
        { garment_id: 2, position: 0, reason: '一' },
        { garment_id: 3, position: 0, reason: '二' },
      ],
    })).toBeNull()
  })
})
