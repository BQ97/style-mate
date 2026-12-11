import { beforeEach, describe, expect, it, vi } from 'vitest'
import { deleteTryOnTask, getTryOnTask, listTryOnTasks } from '@/api/try-on'

const http = vi.hoisted(() => ({ httpGet: vi.fn(), httpDelete: vi.fn() }))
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

describe('try-on history API', () => {
  it('uses the employee routes and discards private result references while the privacy gate is closed', async () => {
    http.httpGet.mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [task] }).mockResolvedValueOnce(task)
    http.httpDelete.mockResolvedValueOnce({ task_id: 8, deleted: true })
    const page = await listTryOnTasks(1)
    expect(page.data[0]).not.toHaveProperty('result')
    expect((await getTryOnTask(8)).task_id).toBe(8)
    await deleteTryOnTask(8)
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
  })
})
