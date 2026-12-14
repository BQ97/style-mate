import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpDelete, httpGet, httpPost } from '@/http/http'
import { createTryOnTask, deleteTryOnTask, dismissTryOnBinding, getDefaultCustomerSubject, getTryOnTask, listTryOnTasks, routeId, setDefaultCustomerSubject, validateTryOnInput } from './try-on'
import type { TryOnInput } from './try-on'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpDelete: vi.fn() }))
const pending = { task_id: 7, status: 'pending', is_simulated: false, subject_id: 4, binding_status: 'none', outfit_id: null, result: null, error_code: null, error_message: null }
beforeEach(() => vi.resetAllMocks())

describe('customer try-on contract', () => {
  it('requires an uploaded path and exactly one valid source', () => {
    expect(() => validateTryOnInput({ subject_id: 0, outfit_id: 1 })).toThrow('主体')
    expect(() => validateTryOnInput({ subject_id: 1, outfit_id: 1, garment_ids: [2] } as unknown as TryOnInput)).toThrow('不能同时')
    for (const ids of [[], [1, 1], [1, 2, 3, 4, 5], [0]])
      expect(() => validateTryOnInput({ subject_id: 1, garment_ids: ids })).toThrow('1–4')
    expect(() => validateTryOnInput({ subject_id: 1, garment_ids: [1, 2, 3, 4] })).not.toThrow()
    expect(routeId('1')).toBe(1)
    for (const id of ['0', '01', '-1', '1e2', '9007199254740992', undefined])
      expect(routeId(id)).toBeNull()
  })
  it('uses authenticated customer task routes and rejects unsafe results and mismatched ids', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 7, status: 'pending', is_simulated: false })
    expect(await createTryOnTask({ subject_id: 4, outfit_id: 3 })).toBe(7)
    expect(httpPost).toHaveBeenCalledWith('/api/customer/try-on/tasks', { subject_id: 4, outfit_id: 3 }, undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpGet).mockResolvedValueOnce(pending).mockResolvedValueOnce({ data: [pending], current_page: 1, per_page: 20, last_page: 1 }).mockResolvedValueOnce({ ...pending, task_id: 9 }).mockResolvedValueOnce({ ...pending, status: 'succeeded', result: { image_ref: 'https://other.invalid/img' } })
    expect((await getTryOnTask(7)).task_id).toBe(7)
    expect((await listTryOnTasks(1)).data).toHaveLength(1)
    await expect(getTryOnTask(7)).rejects.toThrow('编号')
    await expect(getTryOnTask(7)).rejects.toThrow('格式')
    vi.mocked(httpDelete).mockResolvedValueOnce({ task_id: 7, deleted: true }).mockResolvedValueOnce({ task_id: 9, deleted: true })
    await deleteTryOnTask(7)
    expect(httpDelete).toHaveBeenCalledWith('/api/customer/try-on/tasks/7', undefined, undefined, { hideErrorToast: true })
    await expect(deleteTryOnTask(7)).rejects.toThrow('无法确认')
  })
  it('propagates ownership denials without exposing a task', async () => {
    const denied = { statusCode: 404, message: '试穿任务不存在' }
    vi.mocked(httpGet).mockRejectedValue(denied)
    vi.mocked(httpDelete).mockRejectedValue(denied)
    await expect(getTryOnTask(99)).rejects.toEqual(denied)
    await expect(deleteTryOnTask(99)).rejects.toEqual(denied)
  })
  it('reads and confirms a customer default subject', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
    await expect(getDefaultCustomerSubject()).resolves.toEqual({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
    vi.mocked(httpPost).mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    await expect(setDefaultCustomerSubject(13, 12)).resolves.toEqual({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    expect(httpPost).toHaveBeenCalledWith('/api/customer/subjects/13/default', { expected_default_subject_id: 12 }, undefined, undefined, { hideErrorToast: true })
  })
  it('records a dismissed binding prompt', async () => {
    vi.mocked(httpPost).mockResolvedValueOnce({ task_id: 7, binding_status: 'dismissed' })
    await expect(dismissTryOnBinding(7)).resolves.toBeUndefined()
    expect(httpPost).toHaveBeenCalledWith('/api/customer/try-on/tasks/7/dismiss-binding', {}, undefined, undefined, { hideErrorToast: true })
  })
})
