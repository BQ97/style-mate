import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpGet, httpPost } from '@/http/http'
import { confirmRecognitionGarment } from './wardrobe'
import { createRecognitionTask, getRecognitionTask } from './recognition'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpPatch: vi.fn(), httpDelete: vi.fn() }))
const attributes = {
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
  occasions: [],
  occasion_ids: [],
  occasion_labels: [],
}
const confidence = { category: 0.9, subcategory: 0.8, color: 0.7, secondary_color: 0.5, pattern: 0.5, gender: 0.6, top_role: 0.6, seasons: 0.9, occasions: 0.9 }

beforeEach(() => vi.resetAllMocks())

describe('recognition contract', () => {
  it('creates with a public relative path and validates real task responses', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 7, status: 'pending', is_simulated: false })
    await expect(createRecognitionTask('uploads/a.jpg')).resolves.toEqual({ task_id: 7, status: 'pending' })
    expect(httpPost).toHaveBeenCalledWith('/api/customer/wardrobe/recognition-tasks', { image_ref: 'uploads/a.jpg' }, undefined, undefined, { hideErrorToast: true })
    await expect(createRecognitionTask('https://example.com/a.jpg')).rejects.toThrow()
    vi.mocked(httpGet).mockResolvedValue({ task_id: 7, status: 'succeeded', is_simulated: false, result: { attributes: { ...attributes, brand: 'ignored' }, confidence, needs_review: true }, error_code: null, error_message: null })
    const task = await getRecognitionTask(7)
    expect(task.result?.attributes).toEqual(attributes)
    vi.mocked(httpGet).mockResolvedValueOnce({ ...task, is_simulated: false, result: { attributes, confidence: { ...confidence, color: 2 }, needs_review: false } })
    await expect(getRecognitionTask(7)).rejects.toThrow('识别结果格式无效')
    vi.mocked(httpGet).mockResolvedValueOnce({ ...task, task_id: 8, is_simulated: false })
    await expect(getRecognitionTask(7)).rejects.toThrow('任务响应格式无效')
  })

  it('confirms with the original image and task, rejecting mismatched acknowledgements', async () => {
    const payload = {
      image_ref: 'uploads/a.jpg',
      category_id: 1,
      subcategory_id: null,
      color_id: 2,
      secondary_color_id: null,
      pattern_id: null,
      gender: null,
      top_role: null,
      season_ids: [3],
      occasion_ids: [],
      notes: null,
    }
    const garment = {
      ...attributes,
      ...payload,
      id: 9,
      customer_id: 1,
      store_id: null,
      source: 'recognition',
      recognition_task_id: 7,
    }
    vi.mocked(httpPost).mockResolvedValue({ garment })
    await confirmRecognitionGarment(payload, 7)
    expect(httpPost).toHaveBeenCalledWith('/api/customer/wardrobe/items', { ...payload, source: 'recognition', recognition_task_id: 7 }, undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpPost).mockResolvedValue({ garment: { ...garment, recognition_task_id: 8 } })
    await expect(confirmRecognitionGarment(payload, 7)).rejects.toThrow('保存结果无法确认')
  })
})
