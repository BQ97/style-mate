import type { Garment } from '@/api/wardrobe'
import type { StoreProduct } from '@/api/styling'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'
import { clearOutfitDraft, isPieceCompatible, outfitDraft, selectionComposition, setPlanGender, setSource, toggleSelection, validateSelection } from './draft'

vi.mock('@/api/styling', () => ({ getProducts: vi.fn() }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeGarment: vi.fn() }))

const taxonomy = {
  category: 'tops',
  category_id: 1,
  category_label: '上衣',
  subcategory: null,
  subcategory_id: null,
  subcategory_label: null,
  color: null,
  color_id: null,
  color_label: null,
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
}
const garment: Garment = {
  ...taxonomy,
  id: 1,
  customer_id: 1,
  store_id: null,
  image_ref: null,
  gender: 'male',
  top_role: null,
  source: 'manual',
  notes: null,
}
const storeProduct: StoreProduct = {
  ...taxonomy,
  id: 2,
  store_id: 3,
  customer_id: null,
  source: 'store_product',
  sale_status: 'available',
  image_ref: 'a.jpg',
  gender: 'female',
  top_role: null,
  price: null,
  category: 'bottoms',
  category_id: 2,
  category_label: '裤装',
  color: 'black',
  color_id: 1,
  color_label: '黑色',
}
const personal = { id: 1, kind: 'personal' as const, category_id: 1, category_label: '上衣', color_id: null, color_label: null, image_ref: null, gender: 'male' as const }
const product = { id: 2, kind: 'product' as const, category_id: 2, category_label: '裤装', color_id: 1, color_label: '黑色', image_ref: 'a.jpg', gender: 'female' as const }
beforeEach(() => {
  vi.resetAllMocks()
  outfitDraft('session')
  clearOutfitDraft()
})

describe('outfit draft', () => {
  it('retains across pages, discards on session change and restricts sources', () => {
    const draft = outfitDraft('session')
    draft.occasionId = 5
    setSource('mixed')
    toggleSelection(personal)
    toggleSelection(product)
    expect(outfitDraft('session').selected).toHaveLength(2)
    setSource('store_products')
    expect(draft.selected).toEqual([product])
    expect(outfitDraft('another').occasionId).toBeNull()
  })
  it('clears on logout even after page scope is gone', () => {
    const session = ref('session')
    const draft = outfitDraft(session.value, () => session.value)
    draft.occasionId = 5
    session.value = ''
    expect(draft.occasionId).toBeNull()
  })
  it('removes unavailable selections, searches all permitted product pages and retains current data', async () => {
    const draft = outfitDraft('session')
    setSource('mixed')
    toggleSelection(personal)
    toggleSelection(product)
    vi.mocked(getWardrobeGarment).mockRejectedValue({ statusCode: 404 })
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [], lastPage: 2 }).mockResolvedValueOnce({ data: [storeProduct], lastPage: 2 })
    expect(await validateSelection(draft, 'session', () => 'session')).toBe(1)
    expect(draft.selected).toEqual([{ ...product, category: storeProduct.category, subcategory: storeProduct.subcategory, top_role: storeProduct.top_role }])
    expect(getProducts).toHaveBeenCalledTimes(2)
  })
  it('does not silently remove selections on network failure or session change', async () => {
    const draft = outfitDraft('session')
    toggleSelection(personal)
    vi.mocked(getWardrobeGarment).mockRejectedValueOnce(new Error('offline'))
    await expect(validateSelection(draft, 'session', () => 'session')).rejects.toThrow('offline')
    expect(draft.selected).toEqual([personal])
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce(garment)
    await expect(validateSelection(draft, 'session', () => 'other')).rejects.toThrow('登录状态')
  })
  it('rejects incompatible manual pieces and removes them when plan gender changes', () => {
    const draft = outfitDraft('session')
    const unisex = { ...personal, id: 3, gender: 'unisex' as const }
    const unknown = { ...personal, id: 4, gender: null }
    setSource('mixed')
    draft.planGender = 'male'
    expect(isPieceCompatible(unisex, 'female')).toBe(true)
    expect(isPieceCompatible(unknown, 'male')).toBe(false)
    expect(() => toggleSelection(product)).toThrow('不适用于当前方案类型')
    toggleSelection(personal)
    toggleSelection(unisex)
    draft.planGender = ''
    toggleSelection(unknown)
    expect(setPlanGender('female')).toBe(2)
    expect(draft.selected.map(item => item.id)).toEqual([3])
  })
  it('drops incompatible selected pieces during validation after the plan changes', async () => {
    const draft = outfitDraft('session')
    setSource('mixed')
    toggleSelection(personal)
    toggleSelection(product)
    draft.planGender = 'female'
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce(garment)
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [storeProduct], lastPage: 1 })
    expect(await validateSelection(draft, 'session', () => 'session')).toBe(1)
    expect(draft.selected.map(item => item.id)).toEqual([2])
  })
  it('limits manual selection to four items', () => {
    const draft = outfitDraft('session')
    for (let id = 1; id <= 4; id++)
      toggleSelection({ ...personal, id })
    expect(() => toggleSelection({ ...personal, id: 5 })).toThrow('最多选择 4 件')
    expect(draft.selected).toHaveLength(4)
  })
  it('guides users through complete supported outfit compositions without inferring unknown attributes', () => {
    const base = { ...personal, gender: 'female' as const, category: 'tops', subcategory: null, top_role: 'base' as const }
    const inner = { ...personal, id: 3, gender: 'female' as const, category: 'tops', subcategory: null, top_role: 'inner' as const }
    const outer = { ...personal, id: 4, gender: 'female' as const, category: 'outerwear', subcategory: null, top_role: 'outer' as const }
    const pants = { ...product, category: 'bottoms', subcategory: 'pants', top_role: null }
    const skirt = { ...product, id: 5, category: 'bottoms', subcategory: 'skirt', top_role: null }
    const hosiery = { ...product, id: 6, category: 'accessories', subcategory: 'stockings', top_role: null }
    const dress = { ...personal, id: 7, gender: 'female' as const, category: 'dresses', subcategory: null, top_role: null }

    expect(selectionComposition([{ ...base, gender: 'male' }, { ...pants, gender: 'male' }], 'male').complete).toBe(true)
    expect(selectionComposition([inner, pants], 'female').complete).toBe(true)
    expect(selectionComposition([inner, outer, skirt, hosiery], 'female').complete).toBe(true)
    expect(selectionComposition([dress, hosiery], 'female').complete).toBe(true)
    expect(selectionComposition([base, pants, hosiery], 'female').complete).toBe(false)
    expect(selectionComposition([inner, { ...skirt, subcategory: '中长半身裙' }, { ...hosiery, category: 'bottoms', subcategory: '丝袜' }], 'female').complete).toBe(true)
    expect(selectionComposition([{ ...outer, gender: 'male' }, { ...pants, gender: 'male' }], 'male').message).toContain('不能单独')
    expect(selectionComposition([skirt, hosiery], 'female').complete).toBe(false)
    expect(selectionComposition([{ ...base, gender: 'male', top_role: null }, { ...pants, gender: 'male' }], 'male').message).toContain('角色待确认')
    expect(selectionComposition([{ ...pants, subcategory: 'short pants' }, base], 'male').complete).toBe(false)
  })
  it('refreshes labels from current API data instead of trusting cached selection labels', async () => {
    const draft = outfitDraft('session')
    setSource('mixed')
    toggleSelection(personal)
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce({ ...garment, category_id: 8, category_label: '外套' })
    await validateSelection(draft, 'session', () => 'session')
    expect(draft.selected[0]).toMatchObject({ id: 1, category_id: 8, category_label: '外套' })
  })
})
