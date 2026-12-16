import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpGet, httpPost } from '@/http/http'
import { createOutfit, createPlan, getDailyUsage, getOutfit, getPlan, listOutfits, saveOutfit } from './outfit'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn() }))
const result = { description: '通勤', plan_gender: 'male' as const, items: [{ garment_id: 7, position: 2, reason: '外搭' }, { garment_id: 4, position: 1, reason: '内搭' }] }
const outfit = { id: 8, status: 'draft', title: null, description: '通勤', plan_gender: 'male' as const, conditions: { generated_reasons: result.items } }
const snapshot = {
  id: 4,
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
  image_ref: null,
  gender: null,
  top_role: null,
}
const detail = { outfit, items: [{ garment_id: 4, position: 1, item_snapshot: snapshot }] }
beforeEach(() => vi.resetAllMocks())
describe('customer outfit contract', () => {
  it('creates a plan without empty garment_ids and reads ordered validated task output', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 2, status: 'pending', is_simulated: false })
    expect(await createPlan({ source: 'personal_wardrobe', occasion_id: 5, plan_gender: 'male' })).toBe(2)
    expect(httpPost).toHaveBeenCalledWith('/api/customer/outfit-generations', { source: 'personal_wardrobe', occasion_id: 5, plan_gender: 'male' }, undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpGet).mockResolvedValue({ task_id: 2, status: 'succeeded', is_simulated: false, result, error_code: null, error_message: null })
    expect((await getPlan(2)).result?.items.map(i => i.garment_id)).toEqual([4, 7])
    vi.mocked(httpGet).mockResolvedValue({ task_id: 2, status: 'succeeded', is_simulated: false, result: { ...result, items: [result.items[0], result.items[0]] }, error_code: null, error_message: null })
    await expect(getPlan(2)).rejects.toThrow('格式')
  })
  it('reads daily usage and persists a server snapshot with reasons before idempotent save', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ limit: 10, used: 4, remaining: 6, resets_at: '2026-12-13T16:00:00Z' }).mockResolvedValueOnce(detail).mockResolvedValueOnce({ data: [outfit], current_page: 1, per_page: 20, last_page: 1 })
    expect((await getDailyUsage()).remaining).toBe(6)
    vi.mocked(httpPost).mockResolvedValueOnce(detail).mockResolvedValueOnce({ outfit_id: 8, status: 'saved' })
    expect((await createOutfit(result)).items[0].item_snapshot.category_label).toBe('上衣')
    expect(vi.mocked(httpPost).mock.calls[0][1]).toEqual({ description: '通勤', plan_gender: 'male', conditions: { generated_reasons: result.items.map(({ garment_id, reason }) => ({ garment_id, reason })) }, items: [{ garment_id: 7, position: 2 }, { garment_id: 4, position: 1 }] })
    await saveOutfit(8)
    expect((await getOutfit(8)).outfit.id).toBe(8)
    expect((await listOutfits(1, 'draft')).data).toHaveLength(1)
  })
  it('accepts a four piece task result and rejects a fifth item', async () => {
    const items = [
      { garment_id: 11, position: 1, reason: '内搭' },
      { garment_id: 12, position: 2, reason: '外套' },
      { garment_id: 13, position: 3, reason: '半身裙' },
      { garment_id: 14, position: 4, reason: '丝袜' },
    ]
    vi.mocked(httpGet).mockResolvedValueOnce({
      task_id: 2,
      status: 'succeeded',
      is_simulated: false,
      result: { description: '四件套通勤方案', plan_gender: 'female', items },
      error_code: null,
      error_message: null,
    })
    expect((await getPlan(2)).result?.items.map(i => i.garment_id)).toEqual([11, 12, 13, 14])

    vi.mocked(httpGet).mockResolvedValueOnce({
      task_id: 2,
      status: 'succeeded',
      is_simulated: false,
      result: {
        description: '超出限制',
        plan_gender: 'female',
        items: [...items, { garment_id: 15, position: 5, reason: '鞋子' }],
      },
      error_code: null,
      error_message: null,
    })
    await expect(getPlan(2)).rejects.toThrow('格式')
  })
  it('rejects mismatched task, save and malformed snapshots', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ task_id: 99, status: 'pending', is_simulated: false, result: null, error_code: null, error_message: null }).mockResolvedValueOnce({ ...detail, items: [{ ...detail.items[0], item_snapshot: {} }] })
    await expect(getPlan(2)).rejects.toThrow('编号')
    await expect(getOutfit(8)).rejects.toThrow('快照')
    vi.mocked(httpPost).mockResolvedValue({ outfit_id: 9, status: 'saved' })
    await expect(saveOutfit(8)).rejects.toThrow('无法确认')
  })
  it('preserves additional server fields in usage but parses taxonomy snapshots strictly', async () => {
    const usage = { limit: 10, used: 4, remaining: 6, resets_at: '2026-12-13T16:00:00Z', timezone: 'Asia/Shanghai' }
    const deletedItem = { garment_id: null, position: 0, item_snapshot: { ...snapshot, brand: '品牌', seasons: ['spring'], season_ids: [3], season_labels: ['春季'] } }
    vi.mocked(httpGet).mockResolvedValueOnce(usage).mockResolvedValueOnce({ outfit, items: [deletedItem] })
    expect(await getDailyUsage()).toEqual(usage)
    const item = (await getOutfit(8)).items[0]
    expect(item.garment_id).toBeNull()
    expect(item.item_snapshot).toMatchObject({ id: 4, seasons: ['spring'], season_ids: [3], season_labels: ['春季'] })
    expect('brand' in item.item_snapshot).toBe(false)
  })
  it('rejects invalid usage counts and malformed snapshot fields', async () => {
    vi.mocked(httpGet)
      .mockResolvedValueOnce({ limit: 10, used: -1, remaining: 6, resets_at: '2026-12-13T16:00:00Z' })
      .mockResolvedValueOnce({ ...detail, items: [{ ...detail.items[0], garment_id: '4' }] })
    await expect(getDailyUsage()).rejects.toThrow('额度')
    await expect(getOutfit(8)).rejects.toThrow('快照')
  })
})
