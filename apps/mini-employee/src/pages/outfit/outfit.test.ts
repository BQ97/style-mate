import { describe, expect, it } from 'vitest'
import type { Garment } from '@/api/outfit'
import { areGarmentsEligibleForOutfit, filterGarmentsForPlanGender, isValidOutfitComposition, parseOutfitPlanResult } from '@/api/outfit'

function garment(overrides: Partial<Garment> = {}): Garment {
  return {
    id: 1,
    store_id: 7,
    customer_id: null,
    image_ref: 'garments/item.png',
    category: 'tops',
    category_id: 1,
    category_label: '上衣',
    subcategory: null,
    subcategory_id: null,
    subcategory_label: null,
    color: 'blue',
    color_id: 5,
    color_label: '蓝色',
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    seasons: [],
    season_ids: [],
    season_labels: [],
    occasions: [],
    occasion_ids: [],
    occasion_labels: [],
    gender: 'unisex',
    top_role: null,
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
      plan_gender: 'male',
      items: [
        { garment_id: 18, position: 2, reason: '适合当前场合' },
        { garment_id: 12, position: 1, reason: '颜色协调' },
      ],
    })).toEqual({
      description: '适合通勤的搭配',
      plan_gender: 'male',
      items: [
        { garment_id: 12, position: 1, reason: '颜色协调' },
        { garment_id: 18, position: 2, reason: '适合当前场合' },
      ],
    })
  })

  it('accepts a four piece plan and rejects more than four pieces', () => {
    const items = [
      { garment_id: 12, position: 1, reason: '内搭' },
      { garment_id: 13, position: 2, reason: '外套' },
      { garment_id: 14, position: 3, reason: '半身裙' },
      { garment_id: 15, position: 4, reason: '丝袜' },
    ]
    expect(parseOutfitPlanResult({
      description: '四件套通勤方案',
      plan_gender: 'female',
      items,
    })).toEqual({
      description: '四件套通勤方案',
      plan_gender: 'female',
      items,
    })
    expect(parseOutfitPlanResult({
      description: '超出限制',
      plan_gender: 'female',
      items: [...items, { garment_id: 16, position: 5, reason: '鞋子' }],
    })).toBeNull()
  })

  describe('areGarmentsEligibleForOutfit', () => {
    it('only accepts current-store garments that match the selected source', () => {
      expect(areGarmentsEligibleForOutfit([garment()], 'store_wardrobe', 7, 'male')).toBe(true)
      expect(areGarmentsEligibleForOutfit([
        garment({ source: 'store_product', sale_status: 'available' }),
      ], 'store_products', 7, 'male')).toBe(true)
      expect(areGarmentsEligibleForOutfit([
        garment({ source: 'store_product', sale_status: 'unavailable' }),
      ], 'mixed', 7, 'male')).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ store_id: 8 })], 'mixed', 7, 'male')).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ image_ref: null })], 'mixed', 7, 'male')).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ image_ref: '  ' })], 'mixed', 7, 'male')).toBe(false)
    })
    it('rejects garments whose gender does not match the selected plan', () => {
      expect(areGarmentsEligibleForOutfit([garment({ gender: 'male' })], 'mixed', 7, 'male')).toBe(true)
      expect(areGarmentsEligibleForOutfit([garment({ gender: 'male' })], 'mixed', 7, 'female')).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ gender: null })], 'mixed', 7, 'male')).toBe(false)
      expect(areGarmentsEligibleForOutfit([garment({ gender: 'female' })], 'mixed', 7, 'female')).toBe(true)
    })
    it('removes only incompatible garments when the plan gender changes', () => {
      const selected = [
        garment({ id: 1, gender: 'male' }),
        garment({ id: 2, gender: 'female' }),
        garment({ id: 3, gender: 'unisex' }),
        garment({ id: 4, gender: null }),
      ]
      expect(filterGarmentsForPlanGender(selected, 'female').map(item => item.id)).toEqual([2, 3])
      expect(filterGarmentsForPlanGender(selected, 'male').map(item => item.id)).toEqual([1, 3])
    })
  })

  describe('isValidOutfitComposition', () => {
    it('validates explicit male and female combinations without using labels', () => {
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: 'base', gender: 'male' }),
        garment({ id: 2, category: 'bottoms', subcategory: 'pants', gender: 'male' }),
      ], 'male')).toBe(true)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: 'base', gender: 'female' }),
        garment({ id: 2, category: 'bottoms', subcategory: 'skirt', gender: 'female' }),
        garment({ id: 3, category: 'accessories', subcategory: 'stockings', gender: 'female' }),
      ], 'female')).toBe(true)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'dresses', gender: 'female' }),
      ], 'female')).toBe(true)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'dresses', gender: 'female' }),
        garment({ id: 2, category: 'accessories', subcategory: 'stockings', gender: 'female' }),
      ], 'female')).toBe(true)
    })

    it('requires explicit top roles and gender-appropriate bottoms', () => {
      const pants = garment({ id: 2, category: 'bottoms', subcategory: 'pants', gender: 'male' })
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: 'outer', gender: 'male' }),
        pants,
      ], 'male')).toBe(false)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: 'inner', gender: 'male' }),
        garment({ id: 3, category: 'outerwear', top_role: 'outer', gender: 'male' }),
        pants,
      ], 'male')).toBe(true)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: null, category_label: '上衣', gender: 'male' }),
        pants,
      ], 'male')).toBe(false)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'tops', top_role: 'base', gender: 'male' }),
        garment({ id: 4, category: 'bottoms', subcategory: 'skirt', gender: 'male' }),
      ], 'male')).toBe(false)
      expect(isValidOutfitComposition([
        garment({ id: 1, category: 'dresses', gender: 'male' }),
      ], 'male')).toBe(false)
    })

    it('rejects duplicate IDs and more than four garments', () => {
      const top = garment({ id: 1, category: 'tops', top_role: 'base', gender: 'male' })
      const pants = garment({ id: 2, category: 'bottoms', subcategory: 'pants', gender: 'male' })
      expect(isValidOutfitComposition([top, { ...top }, pants], 'male')).toBe(false)
      expect(isValidOutfitComposition([
        top,
        garment({ id: 2, category: 'outerwear', top_role: 'outer', gender: 'male' }),
        pants,
        garment({ id: 3, category: 'accessories', subcategory: 'belt', gender: 'male' }),
        garment({ id: 4, category: 'accessories', subcategory: 'hat', gender: 'male' }),
      ], 'male')).toBe(false)
    })
  })

  it('rejects empty or malformed results instead of showing a fabricated plan', () => {
    expect(parseOutfitPlanResult(null)).toBeNull()
    expect(parseOutfitPlanResult({ description: '空方案', plan_gender: 'male', items: [] })).toBeNull()
    expect(parseOutfitPlanResult({
      description: '无效衣物',
      plan_gender: 'male',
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
