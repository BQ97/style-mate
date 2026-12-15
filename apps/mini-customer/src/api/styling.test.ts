import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpGet, httpPatch } from '@/http/http'
import { getPreferences, getProducts, updatePreferences } from './styling'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPatch: vi.fn() }))
const empty = { occasions: [], styles: [], preferred_colors: [], avoided_colors: [], seasons: [], budget_max: null, size_preferences: [] }
const product = { id: 9, store_id: 2, customer_id: null, source: 'store_product', sale_status: 'available', category: 'tops', color: null, image_ref: null, gender: 'unisex', price: '12.00' }
beforeEach(() => vi.resetAllMocks())
describe('styling API', () => {
  it('reads and clears all optional preferences', async () => {
    vi.mocked(httpGet).mockResolvedValue({ preferences: empty })
    vi.mocked(httpPatch).mockResolvedValue({ preferences: empty })
    expect(await getPreferences()).toEqual(empty)
    expect(await updatePreferences(empty)).toEqual(empty)
    expect(httpPatch).toHaveBeenCalledWith('/api/customer/system/preferences', empty, undefined, undefined, { hideErrorToast: true })
  })
  it('rejects malformed preference responses', async () => {
    vi.mocked(httpGet).mockResolvedValue({ preferences: { ...empty, seasons: null } })
    await expect(getPreferences()).rejects.toThrow()
  })
  it('uses the authorized products endpoint and rejects private or unavailable records', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ data: [product], current_page: 1, last_page: 1, per_page: 20 })
    expect((await getProducts(1, { color: 'black', max_price: 50 })).data).toEqual([product])
    expect(httpGet).toHaveBeenCalledWith('/api/customer/products', { current_page: 1, per_page: 20, color: 'black', max_price: 50 }, undefined, { hideErrorToast: true })
    for (const bad of [{ ...product, sale_status: 'unavailable' }, { ...product, customer_id: 1 }, { ...product, source: 'manual' }, { ...product, gender: 'invalid' }]) {
      vi.mocked(httpGet).mockResolvedValueOnce({ data: [bad], current_page: 1, last_page: 1, per_page: 20 })
      await expect(getProducts(1)).rejects.toThrow()
    }
  })
})
