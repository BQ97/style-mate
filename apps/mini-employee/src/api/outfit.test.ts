import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createOutfitGeneration, getOutfitGeneration, parseOutfitTask, saveOutfit } from './outfit'
import { savedOutfit, savedOutfits } from './saved-outfits'

const http = vi.hoisted(() => ({ http: vi.fn(), httpGet: vi.fn(), httpPost: vi.fn() }))
vi.mock('@/http/http', () => http)

const result = {
  description: '通勤整体说明',
  plan_gender: 'male',
  items: [
    { garment_id: 1, position: 1, reason: '协调' },
    { garment_id: 2, position: 2, reason: '舒适' },
  ],
}

beforeEach(() => vi.resetAllMocks())

describe('employee outfit task API', () => {
  it('parses generated outfit id and summary from the task response', () => {
    expect(parseOutfitTask({
      task_id: 3,
      status: 'succeeded',
      is_simulated: false,
      outfit_id: 55,
      summary: '通勤简约',
      result: { ...result, outfit_id: 55, summary: '通勤简约' },
      error_code: null,
      error_message: null,
    })).toMatchObject({
      task_id: 3,
      outfit_id: 55,
      summary: '通勤简约',
      result: { description: '通勤整体说明', plan_gender: 'male' },
    })
    expect(() => parseOutfitTask({ task_id: 3, status: 'succeeded', is_simulated: false, result, error_code: null, error_message: null })).toThrow('方案编号')
    expect(() => parseOutfitTask({ task_id: 3, status: 'pending', is_simulated: false, outfit_id: null, result, error_code: null, error_message: null })).toThrow()
  })

  it('validates generation creation and auto-save responses', async () => {
    http.httpPost.mockResolvedValueOnce({ task_id: 3, status: 'pending', is_simulated: false })
    await expect(createOutfitGeneration({ source: 'store_wardrobe', occasion_id: 5, plan_gender: 'male' }))
      .resolves
      .toEqual({ task_id: 3, status: 'pending', is_simulated: false })
    expect(http.httpPost).toHaveBeenCalledWith('/employee/outfit-generations', {
      source: 'store_wardrobe',
      occasion_id: 5,
      plan_gender: 'male',
    })
    http.httpPost.mockResolvedValueOnce({ outfit_id: 55, status: 'saved', summary: '通勤简约' })
    await expect(saveOutfit(55)).resolves.toMatchObject({ outfit_id: 55, status: 'saved', summary: '通勤简约' })
    expect(http.httpPost).toHaveBeenCalledWith('/employee/outfits/55/save', {})
    http.httpPost.mockResolvedValueOnce({ outfit_id: 56, status: 'saved' })
    await expect(saveOutfit(55)).rejects.toThrow('保存结果无法确认')
    http.httpGet.mockResolvedValueOnce({ task_id: 3, status: 'succeeded', is_simulated: false, outfit_id: 55, summary: '通勤简约', result: { ...result, outfit_id: 55 }, error_code: null, error_message: null })
    await expect(getOutfitGeneration(3)).resolves.toMatchObject({ task_id: 3, outfit_id: 55, summary: '通勤简约' })
  })

  it('parses employee saved outfit detail with summary and relative images', async () => {
    http.httpGet.mockResolvedValueOnce({
      outfit: {
        id: 8,
        status: 'saved',
        title: '通勤方案',
        summary: '通勤简约',
        description: '说明',
        conditions: null,
        plan_gender: 'male',
        mannequin_image_ref: null,
        favorited: false,
        store_id: 2,
        service_id: null,
      },
      items: [{
        garment_id: 1,
        position: 1,
        item_snapshot: { id: 1, image_ref: 'garments/a.png', category: 'tops', source: 'manual', gender: 'male', top_role: 'base' },
      }],
    })
    const detail = await savedOutfit(8)
    expect(detail.outfit.summary).toBe('通勤简约')
    expect(detail.items[0].item_snapshot.image_ref).toBe('garments/a.png')
  })

  it('requests saved outfits with the status filter and accepts saved items', async () => {
    http.httpGet.mockResolvedValueOnce({
      current_page: 1,
      last_page: 1,
      data: [{
        id: 8,
        status: 'saved',
        title: '通勤方案',
        summary: '通勤简约',
        description: null,
        conditions: null,
        plan_gender: 'male',
        mannequin_image_ref: null,
        favorited: false,
        store_id: 2,
        service_id: null,
      }],
    })
    const page = await savedOutfits(1)
    expect(http.httpGet).toHaveBeenCalledWith(
      '/employee/outfits',
      { current_page: 1, per_page: 20, status: 'saved' },
      undefined,
      expect.objectContaining({ hideErrorToast: true }),
    )
    expect(page.data).toHaveLength(1)
    expect(page.data[0]?.id).toBe(8)
    expect(page.lastPage).toBe(1)
  })
})
