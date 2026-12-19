import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createTryOnTask, deleteTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'

const http = vi.hoisted(() => ({ httpGet: vi.fn(), httpDelete: vi.fn(), httpPost: vi.fn() }))
vi.mock('@/http/http', () => http)

const task = {
  task_id: 8,
  status: 'succeeded',
  is_simulated: false,
  subject_id: 21,
  binding_status: 'not_applicable',
  outfit_id: 4,
  outfit: { id: 4, title: '通勤方案', status: 'saved' },
  result: { image_ref: 'results/private-result.png' },
  error_code: null,
  error_message: null,
}

beforeEach(() => vi.resetAllMocks())

describe('try-on API', () => {
  it('creates a real task, filters list by outfit and retains the result image reference', async () => {
    http.httpGet.mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [task] }).mockResolvedValueOnce(task)
    http.httpDelete.mockResolvedValueOnce({ task_id: 8, deleted: true })
    http.httpPost.mockResolvedValueOnce({ task_id: 8, status: 'pending', is_simulated: false })
    const input = { subject_id: 21, outfit_id: 4 }
    expect(await createTryOnTask(input)).toBe(8)
    const page = await listTryOnTasks(1, 4)
    expect(page.data[0].result).toEqual({ image_ref: 'results/private-result.png' })
    expect(page.lastPage).toBe(1)
    expect((await getTryOnTask(8, 4)).task_id).toBe(8)
    await deleteTryOnTask(8)
    expect(http.httpPost).toHaveBeenCalledWith('/employee/try-on/tasks', input)
    expect(http.httpGet).toHaveBeenNthCalledWith(1, '/employee/try-on/tasks', { current_page: 1, per_page: 20, outfit_id: 4 })
    expect(http.httpGet).toHaveBeenNthCalledWith(2, '/employee/try-on/tasks/8')
    expect(http.httpDelete).toHaveBeenCalledWith('/employee/try-on/tasks/8')
  })

  it('rejects simulated, malformed, mismatched and invalid input instead of displaying it', async () => {
    http.httpGet.mockResolvedValueOnce({ ...task, is_simulated: true })
      .mockResolvedValueOnce({ ...task, task_id: 9 })
      .mockResolvedValueOnce({ ...task, outfit_id: 9 })
      .mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [{ ...task, status: 'unknown' }] })
    await expect(getTryOnTask(8)).rejects.toThrow()
    await expect(getTryOnTask(8)).rejects.toThrow('编号不匹配')
    await expect(getTryOnTask(8, 4)).rejects.toThrow('编号不匹配')
    await expect(listTryOnTasks(1)).rejects.toThrow()
    http.httpDelete.mockResolvedValueOnce({ task_id: 9, deleted: true })
    await expect(deleteTryOnTask(8)).rejects.toThrow()
    http.httpPost.mockResolvedValueOnce({ task_id: 8, status: 'pending', is_simulated: true })
    await expect(createTryOnTask({ subject_id: 21, garment_ids: [1] })).rejects.toThrow()
    await expect(createTryOnTask({ subject_id: 21, garment_ids: [1, 2, 3, 4, 5] })).rejects.toThrow('1–4 件')
    await expect(createTryOnTask({ subject_id: 21, outfit_id: 4, garment_ids: [1] } as never)).rejects.toThrow('不能同时选择')
    http.httpGet.mockResolvedValueOnce({ ...task, result: null })
    await expect(getTryOnTask(8)).rejects.toThrow()
  })
})
