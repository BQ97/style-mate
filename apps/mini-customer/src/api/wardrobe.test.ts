import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpDelete, httpGet, httpPatch, httpPost } from '@/http/http'
import { createWardrobeGarment, deleteWardrobeGarment, getWardrobeGarment, getWardrobePage, updateWardrobeGarment } from './wardrobe'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpPatch: vi.fn(), httpDelete: vi.fn() }))
const garment = { id: 8, customer_id: 4, store_id: null, image_ref: null, category: 'tops', subcategory: null, color: 'black', secondary_color: null, pattern: null, gender: null, top_role: null, seasons: ['spring'], occasions: ['daily'], source: 'manual', notes: null }
const page = { data: [garment], current_page: 2, per_page: 20, last_page: 3, total: 45 }
beforeEach(() => vi.resetAllMocks())

describe('wardrobe API', () => {
  it('sends supported exact filters and current_page to the personal endpoint', async () => {
    vi.mocked(httpGet).mockResolvedValue(page)
    const filters = { category: 'tops', color: 'black', season: 'spring', occasion: 'daily', source: 'manual' as const }
    await expect(getWardrobePage(2, 20, filters)).resolves.toEqual(page)
    expect(httpGet).toHaveBeenCalledWith('/api/customer/wardrobe/items', { current_page: 2, per_page: 20, ...filters }, undefined, { hideErrorToast: true })
  })
  it('rejects malformed, foreign-store, or incorrectly paginated data', async () => {
    for (const bad of [{ ...page, current_page: 1 }, { ...page, data: [{ ...garment, store_id: 7 }] }, { ...page, data: [{ ...garment, seasons: 'spring' }] }]) {
      vi.mocked(httpGet).mockResolvedValueOnce(bad)
      await expect(getWardrobePage(2, 20, {})).rejects.toThrow()
    }
  })
  it('validates detail identity and rejects malformed ids before requesting', async () => {
    vi.mocked(httpGet).mockResolvedValue({ garment })
    await expect(getWardrobeGarment(8)).resolves.toEqual(garment)
    expect(httpGet).toHaveBeenCalledWith('/api/customer/wardrobe/items/8', undefined, undefined, { hideErrorToast: true })
    await expect(getWardrobeGarment(9)).rejects.toThrow()
    await expect(getWardrobeGarment(0)).rejects.toThrow()
    expect(httpGet).toHaveBeenCalledTimes(2)
  })
  it('creates without an image, patches without changing source, and verifies deletion', async () => {
    const attributes = { image_ref: null, category: 'tops', subcategory: null, color: null, secondary_color: null, pattern: null, gender: null, top_role: null, seasons: [], occasions: [], notes: null }
    vi.mocked(httpPost).mockResolvedValue({ garment })
    vi.mocked(httpPatch).mockResolvedValue({ garment })
    vi.mocked(httpDelete).mockResolvedValue({ garment_id: 8, deleted: true })
    await createWardrobeGarment(attributes)
    expect(httpPost).toHaveBeenCalledWith('/api/customer/wardrobe/items', { ...attributes, source: 'manual' }, undefined, undefined, { hideErrorToast: true })
    await updateWardrobeGarment(8, { image_ref: 'uploads/a.png' })
    expect(httpPatch).toHaveBeenCalledWith('/api/customer/wardrobe/items/8', { image_ref: 'uploads/a.png' }, undefined, undefined, { hideErrorToast: true })
    await deleteWardrobeGarment(8)
    expect(httpDelete).toHaveBeenCalledWith('/api/customer/wardrobe/items/8', undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpDelete).mockResolvedValue({ garment_id: 9, deleted: true })
    await expect(deleteWardrobeGarment(8)).rejects.toThrow()
    await expect(updateWardrobeGarment(0, {})).rejects.toThrow()
  })
})
