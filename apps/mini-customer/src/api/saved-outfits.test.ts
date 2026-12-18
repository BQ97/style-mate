import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpDelete, httpGet, httpPost } from '@/http/http'
import { createMannequinRender, deleteSavedOutfit, mannequinRender, savedOutfit, savedOutfits, setSavedFavorite } from './saved-outfits'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpDelete: vi.fn() }))
const outfit = { id: 8, status: 'saved', title: null, description: '通勤', plan_gender: null, conditions: { generated_reasons: [{ garment_id: 3, reason: '协调' }] }, store_id: null, service_id: null, mannequin_image_ref: null, favorited: false }
const snapshot = {
  id: 3,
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
  image_ref: '20261213/a.jpg',
  gender: null,
  top_role: null,
}
const detail = { outfit, items: [{ garment_id: null, position: 2, item_snapshot: snapshot }] }
const options = { hideErrorToast: true }
beforeEach(() => vi.resetAllMocks())

describe('saved outfit API', () => {
  it('filters saved favorites and preserves deleted garment snapshots', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ data: [outfit], current_page: 1, per_page: 20, last_page: 2 }).mockResolvedValueOnce(detail)
    expect((await savedOutfits(1, true)).lastPage).toBe(2)
    expect(httpGet).toHaveBeenCalledWith('/customer/outfits', { current_page: 1, per_page: 20, status: 'saved', favorited: true }, undefined, options)
    expect((await savedOutfit(8)).items[0]).toEqual({ ...detail.items[0], item_snapshot: { ...snapshot, source: null } })
  })
  it('does not disclose foreign or malformed responses as a valid detail', async () => {
    vi.mocked(httpGet).mockRejectedValueOnce({ code: 404 }).mockResolvedValueOnce({ ...detail, outfit: { ...outfit, id: 9 } })
    await expect(savedOutfit(8)).rejects.toMatchObject({ code: 404 })
    await expect(savedOutfit(8)).rejects.toThrow('编号')
  })
  it('validates favorite and deletion acknowledgements', async () => {
    vi.mocked(httpPost).mockResolvedValue({ outfit_id: 8, favorited: true, favorited_at: '2026-12-13T00:00:00Z' })
    await setSavedFavorite(8, true)
    expect(httpPost).toHaveBeenCalledWith('/customer/outfits/8/favorites', {}, undefined, undefined, options)
    vi.mocked(httpDelete).mockResolvedValueOnce({ outfit_id: 8, favorited: false, favorited_at: null }).mockResolvedValueOnce({ outfit_id: 9, deleted: true })
    await setSavedFavorite(8, false)
    await expect(deleteSavedOutfit(8)).rejects.toThrow('无法确认')
  })
  it('tracks independent tasks, rejecting another outfit or invalid result paths', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 12, status: 'pending', is_simulated: false })
    expect(await createMannequinRender(8)).toBe(12)
    const task = { task_id: 12, outfit_id: 8, status: 'failed', is_simulated: false, result: null, error_code: 'stale_outfit', error_message: '方案已变化' }
    vi.mocked(httpGet).mockResolvedValueOnce(task).mockResolvedValueOnce({ ...task, outfit_id: 9 }).mockResolvedValueOnce({ ...task, status: 'succeeded', result: { image_ref: '../old.jpg' } }).mockResolvedValueOnce({ ...task, status: 'succeeded', result: { image_ref: 'renders/current.png' } })
    expect((await mannequinRender(12, 8)).error_code).toBe('stale_outfit')
    await expect(mannequinRender(12, 8)).rejects.toThrow('格式')
    await expect(mannequinRender(12, 8)).rejects.toThrow('格式')
    expect((await mannequinRender(12, 8)).image_ref).toBe('renders/current.png')
  })
})
