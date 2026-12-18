import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpGet, httpPatch } from '@/http/http'
import { getPreferences, getProducts, updatePreferences } from './styling'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPatch: vi.fn() }))
const empty = {
  occasion_ids: [],
  occasion_labels: [],
  styles: [],
  preferred_color_ids: [],
  preferred_color_labels: [],
  avoided_color_ids: [],
  avoided_color_labels: [],
  season_ids: [],
  season_labels: [],
  budget_max: null,
  size_preferences: [],
}
const input = { occasion_ids: [], styles: [], preferred_color_ids: [], avoided_color_ids: [], season_ids: [], budget_max: null, size_preferences: [] }
const product = {
  id: 9,
  store_id: 2,
  customer_id: null,
  source: 'store_product',
  sale_status: 'available',
  category: 'tops',
  category_id: 1,
  category_label: '上衣',
  subcategory: null,
  subcategory_id: null,
  subcategory_label: null,
  color: 'black',
  color_id: 1,
  color_label: '黑色',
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
  image_ref: null,
  gender: 'unisex',
  top_role: 'base',
  price: '12.00',
}
beforeEach(() => vi.resetAllMocks())
describe('styling API', () => {
  it('reads and clears all optional preferences', async () => {
    vi.mocked(httpGet).mockResolvedValue({ preferences: { ...empty, occasion_ids: [5], occasion_labels: ['日常'], preferred_color_ids: [2], preferred_color_labels: ['黑色'] } })
    vi.mocked(httpPatch).mockResolvedValue({ preferences: { ...empty, occasion_ids: [5], occasion_labels: ['日常'], preferred_color_ids: [2], preferred_color_labels: ['黑色'] } })
    expect((await getPreferences()).occasion_labels).toEqual(['日常'])
    expect((await updatePreferences({ ...input, occasion_ids: [5], preferred_color_ids: [2] })).preferred_color_labels).toEqual(['黑色'])
    expect(httpPatch).toHaveBeenCalledWith('/customer/system/preferences', { ...input, occasion_ids: [5], preferred_color_ids: [2] }, undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpPatch).mockResolvedValue({ preferences: empty })
    expect(await updatePreferences(input)).toEqual(empty)
  })
  it('rejects malformed preference responses', async () => {
    vi.mocked(httpGet).mockResolvedValue({ preferences: { ...empty, season_ids: null } })
    await expect(getPreferences()).rejects.toThrow()
  })
  it('uses the authorized products endpoint and rejects private or unavailable records', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ data: [product], current_page: 1, last_page: 1, per_page: 20 })
    expect((await getProducts(1, { color_id: 1, max_price: 50 })).data).toEqual([product])
    expect(httpGet).toHaveBeenCalledWith('/customer/products', { current_page: 1, per_page: 20, color_id: 1, max_price: 50 }, undefined, { hideErrorToast: true })
    for (const bad of [{ ...product, sale_status: 'unavailable' }, { ...product, customer_id: 1 }, { ...product, source: 'manual' }, { ...product, gender: 'invalid' }, { ...product, top_role: 'unknown' }]) {
      vi.mocked(httpGet).mockResolvedValueOnce({ data: [bad], current_page: 1, last_page: 1, per_page: 20 })
      await expect(getProducts(1)).rejects.toThrow()
    }
  })
})
