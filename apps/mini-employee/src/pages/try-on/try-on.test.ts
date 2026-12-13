import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createTryOnTask, deleteTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'

const http = vi.hoisted(() => ({ httpGet: vi.fn(), httpDelete: vi.fn(), httpPost: vi.fn() }))
vi.mock('@/http/http', () => http)

const task = {
  task_id: 8,
  status: 'succeeded',
  is_simulated: false,
  outfit_id: null,
  result: { image_ref: 'private-result' },
  error_code: null,
  error_message: null,
}

beforeEach(() => vi.resetAllMocks())

describe('try-on API', () => {
  it('creates a real task and retains the returned result image reference', async () => {
    http.httpGet.mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [task] }).mockResolvedValueOnce(task)
    http.httpDelete.mockResolvedValueOnce({ task_id: 8, deleted: true })
    http.httpPost.mockResolvedValueOnce({ task_id: 8, status: 'pending', is_simulated: false })
    const input = { person_image_ref: 'uploads/person.png', outfit_id: 4 }
    expect(await createTryOnTask(input)).toBe(8)
    const page = await listTryOnTasks(1)
    expect(page.data[0].result).toEqual({ image_ref: 'private-result' })
    expect((await getTryOnTask(8)).task_id).toBe(8)
    await deleteTryOnTask(8)
    expect(http.httpPost).toHaveBeenCalledWith('/employee/try-on/tasks', input)
    expect(http.httpGet).toHaveBeenNthCalledWith(1, '/employee/try-on/tasks', { current_page: 1, per_page: 20 })
    expect(http.httpGet).toHaveBeenNthCalledWith(2, '/employee/try-on/tasks/8')
    expect(http.httpDelete).toHaveBeenCalledWith('/employee/try-on/tasks/8')
  })

  it('rejects simulated, malformed and mismatched responses instead of displaying them', async () => {
    http.httpGet.mockResolvedValueOnce({ ...task, is_simulated: true })
      .mockResolvedValueOnce({ ...task, task_id: 9 })
      .mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [{ ...task, status: 'unknown' }] })
    await expect(getTryOnTask(8)).rejects.toThrow()
    await expect(getTryOnTask(8)).rejects.toThrow('编号不匹配')
    await expect(listTryOnTasks(1)).rejects.toThrow()
    http.httpDelete.mockResolvedValueOnce({ task_id: 9, deleted: true })
    await expect(deleteTryOnTask(8)).rejects.toThrow()
    http.httpPost.mockResolvedValueOnce({ task_id: 8, status: 'pending', is_simulated: true })
    await expect(createTryOnTask({ person_image_ref: 'uploads/person.png', garment_ids: [1] })).rejects.toThrow()
    http.httpGet.mockResolvedValueOnce({ ...task, result: null })
    await expect(getTryOnTask(8)).rejects.toThrow()
  })
})
