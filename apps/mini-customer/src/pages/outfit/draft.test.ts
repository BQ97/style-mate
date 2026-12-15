import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'
import { clearOutfitDraft, isPieceCompatible, outfitDraft, setPlanGender, setSource, toggleSelection, validateSelection } from './draft'

vi.mock('@/api/styling', () => ({ getProducts: vi.fn() }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeGarment: vi.fn() }))
const personal = { id: 1, kind: 'personal' as const, category: 'tops', color: null, image_ref: null, gender: 'male' as const }
const product = { id: 2, kind: 'product' as const, category: 'pants', color: 'black', image_ref: 'a.jpg', gender: 'female' as const }
beforeEach(() => {
  vi.resetAllMocks()
  outfitDraft('session')
  clearOutfitDraft()
})

describe('outfit draft', () => {
  it('retains across pages, discards on session change and restricts sources', () => {
    const draft = outfitDraft('session')
    draft.occasion = 'daily'
    setSource('mixed')
    toggleSelection(personal)
    toggleSelection(product)
    expect(outfitDraft('session').selected).toHaveLength(2)
    setSource('store_products')
    expect(draft.selected).toEqual([product])
    expect(outfitDraft('another').occasion).toBe('')
  })
  it('clears on logout even after page scope is gone', () => {
    const session = ref('session')
    const draft = outfitDraft(session.value, () => session.value)
    draft.occasion = 'daily'
    session.value = ''
    expect(draft.occasion).toBe('')
  })
  it('removes unavailable selections, searches all permitted product pages and retains current data', async () => {
    const draft = outfitDraft('session')
    setSource('mixed')
    toggleSelection(personal)
    toggleSelection(product)
    vi.mocked(getWardrobeGarment).mockRejectedValue({ statusCode: 404 })
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [], lastPage: 2 }).mockResolvedValueOnce({ data: [{ ...product, store_id: 3, customer_id: null, source: 'store_product', sale_status: 'available', price: null }], lastPage: 2 })
    expect(await validateSelection(draft, 'session', () => 'session')).toBe(1)
    expect(draft.selected).toEqual([product])
    expect(getProducts).toHaveBeenCalledTimes(2)
  })
  it('does not silently remove selections on network failure or session change', async () => {
    const draft = outfitDraft('session')
    toggleSelection(personal)
    vi.mocked(getWardrobeGarment).mockRejectedValueOnce(new Error('offline'))
    await expect(validateSelection(draft, 'session', () => 'session')).rejects.toThrow('offline')
    expect(draft.selected).toEqual([personal])
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce({ ...personal, customer_id: 1, store_id: null, source: 'manual', subcategory: null, secondary_color: null, pattern: null, gender: null, top_role: null, seasons: [], occasions: [], notes: null })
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
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce({ ...personal, customer_id: 1, store_id: null, source: 'manual', subcategory: null, secondary_color: null, pattern: null, top_role: null, seasons: [], occasions: [], notes: null })
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [{ ...product, store_id: 3, customer_id: null, source: 'store_product', sale_status: 'available', price: null }], lastPage: 1 })
    expect(await validateSelection(draft, 'session', () => 'session')).toBe(1)
    expect(draft.selected.map(item => item.id)).toEqual([2])
  })
})
