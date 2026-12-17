import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpDelete, httpGet, httpPatch, httpPost } from '@/http/http'
import { confirmRecognitionGarment, createWardrobeGarment, deleteWardrobeGarment, getWardrobeGarment, getWardrobePage, updateWardrobeGarment } from './wardrobe'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpPatch: vi.fn(), httpDelete: vi.fn() }))
const garment = {
  id: 8,
  customer_id: 4,
  store_id: null,
  image_ref: null,
  category: 'tops',
  category_id: 1,
  category_label: '上衣',
  subcategory: null,
  subcategory_id: null,
  subcategory_label: null,
  color: 'black',
  color_id: 2,
  color_label: '黑色',
  secondary_color: null,
  secondary_color_id: null,
  secondary_color_label: null,
  pattern: null,
  pattern_id: null,
  pattern_label: null,
  gender: null,
  top_role: null,
  seasons: ['spring'],
  season_ids: [3],
  season_labels: ['春季'],
  occasions: ['daily'],
  occasion_ids: [5],
  occasion_labels: ['日常'],
  source: 'manual',
  notes: null,
}
const page = { data: [garment], current_page: 2, per_page: 20, last_page: 3, total: 45 }
beforeEach(() => vi.resetAllMocks())

describe('wardrobe API', () => {
  it('sends supported exact filters and current_page to the personal endpoint', async () => {
    vi.mocked(httpGet).mockResolvedValue(page)
    const filters = { category_id: 1, color_id: 2, season_id: 3, occasion_id: 5, source: 'manual' as const }
    await expect(getWardrobePage(2, 20, filters)).resolves.toEqual(page)
    expect(httpGet).toHaveBeenCalledWith('/api/customer/wardrobe/items', { current_page: 2, per_page: 20, ...filters }, undefined, { hideErrorToast: true })
  })
  it('rejects malformed, foreign-store, or incorrectly paginated data', async () => {
    for (const bad of [
      { ...page, current_page: 1 },
      { ...page, data: [{ ...garment, store_id: 7 }] },
      { ...page, data: [{ ...garment, seasons: 'spring' }] },
      { ...page, data: [{ ...garment, category_id: 0 }] },
    ]) {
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
  it('requires an image for creation, patches without changing source, and verifies deletion', async () => {
    const attributes = {
      image_ref: 'uploads/a.png',
      category_id: 1,
      subcategory_id: null,
      color_id: null,
      secondary_color_id: null,
      pattern_id: null,
      gender: null,
      top_role: null,
      season_ids: [],
      occasion_ids: [],
      notes: null,
    }
    vi.mocked(httpPost).mockResolvedValue({ garment })
    vi.mocked(httpPatch).mockResolvedValue({ garment })
    vi.mocked(httpDelete).mockResolvedValue({ garment_id: 8, deleted: true })
    await expect(createWardrobeGarment({ ...attributes, image_ref: null })).rejects.toThrow('请先选择并上传衣物照片')
    await expect(confirmRecognitionGarment({ ...attributes, image_ref: null }, 7)).rejects.toThrow('请先选择并上传衣物照片')
    expect(httpPost).not.toHaveBeenCalled()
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
