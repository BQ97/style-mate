import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpDelete, httpGet, httpPost } from '@/http/http'
import { createTryOnTask, deleteTryOnTask, dismissTryOnBinding, getCustomerSubject, getDefaultCustomerSubject, getTryOnTask, listTryOnTasks, retryCustomerSubject, routeId, setDefaultCustomerSubject, setProfileDefaultCustomerSubject, uploadCustomerSubject, validateTryOnInput } from './try-on'
import type { TryOnInput } from './try-on'

vi.mock('@/http/http', () => ({ httpGet: vi.fn(), httpPost: vi.fn(), httpDelete: vi.fn() }))
const pending = { task_id: 7, status: 'pending', is_simulated: false, subject_id: 4, binding_status: 'none', outfit_id: 3, result: null, error_code: null, error_message: null }
beforeEach(() => vi.resetAllMocks())

describe('customer try-on contract', () => {
  it('requires an uploaded path and exactly one valid source', () => {
    expect(() => validateTryOnInput({ subject_id: 0, outfit_id: 1 })).toThrow('主体')
    expect(() => validateTryOnInput({ subject_id: 1, outfit_id: 1, garment_ids: [2] } as unknown as TryOnInput)).toThrow('不能同时')
    for (const ids of [[], [1, 1], [1, 2, 3, 4, 5], [0]])
      expect(() => validateTryOnInput({ subject_id: 1, garment_ids: ids })).toThrow('1–4')
    expect(() => validateTryOnInput({ subject_id: 1, garment_ids: [1, 2, 3, 4] })).not.toThrow()
    expect(() => validateTryOnInput({ subject_id: 1, outfit_id: 1, apply_as_default_subject: true })).not.toThrow()
    expect(() => validateTryOnInput({ subject_id: 1, outfit_id: 1, apply_as_default_subject: 'true' } as unknown as TryOnInput)).toThrow('默认主体')
    expect(routeId('1')).toBe(1)
    for (const id of ['0', '01', '-1', '1e2', '9007199254740992', undefined])
      expect(routeId(id)).toBeNull()
  })
  it('uses authenticated customer task routes and rejects unsafe results and mismatched ids', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 7, status: 'pending', is_simulated: false })
    expect(await createTryOnTask({ subject_id: 4, outfit_id: 3 })).toBe(7)
    expect(httpPost).toHaveBeenCalledWith('/customer/try-on/tasks', { subject_id: 4, outfit_id: 3 }, undefined, undefined, { hideErrorToast: true })
    vi.mocked(httpGet).mockResolvedValueOnce(pending).mockResolvedValueOnce({ data: [pending], current_page: 1, per_page: 20, last_page: 1 }).mockResolvedValueOnce({ ...pending, task_id: 9 }).mockResolvedValueOnce({ ...pending, status: 'succeeded', result: { image_ref: 'https://other.invalid/img' } })
    expect((await getTryOnTask(7, 3)).task_id).toBe(7)
    expect((await listTryOnTasks(1, 3)).data).toHaveLength(1)
    expect(httpGet).toHaveBeenLastCalledWith('/customer/try-on/tasks', { current_page: 1, per_page: 20, outfit_id: 3 }, undefined, { hideErrorToast: true })
    await expect(getTryOnTask(7, 3)).rejects.toThrow('编号')
    await expect(getTryOnTask(7, 3)).rejects.toThrow('格式')
    vi.mocked(httpDelete).mockResolvedValueOnce({ task_id: 7, deleted: true }).mockResolvedValueOnce({ task_id: 9, deleted: true })
    await deleteTryOnTask(7)
    expect(httpDelete).toHaveBeenCalledWith('/customer/try-on/tasks/7', undefined, undefined, { hideErrorToast: true })
    await expect(deleteTryOnTask(7)).rejects.toThrow('无法确认')
  })
  it('sends the apply-as-default option only when requested', async () => {
    vi.mocked(httpPost).mockResolvedValue({ task_id: 7, status: 'pending', is_simulated: false })
    await createTryOnTask({ subject_id: 4, outfit_id: 3, apply_as_default_subject: true })
    expect(httpPost).toHaveBeenCalledWith('/customer/try-on/tasks', { subject_id: 4, outfit_id: 3, apply_as_default_subject: true }, undefined, undefined, { hideErrorToast: true })
  })
  it('propagates ownership denials without exposing a task', async () => {
    const denied = { statusCode: 404, message: '试穿任务不存在' }
    vi.mocked(httpGet).mockRejectedValue(denied)
    vi.mocked(httpDelete).mockRejectedValue(denied)
    await expect(getTryOnTask(99)).rejects.toEqual(denied)
    await expect(deleteTryOnTask(99)).rejects.toEqual(denied)
  })
  it('rejects a task that belongs to another outfit', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce(pending)
    await expect(getTryOnTask(7, 4)).rejects.toThrow('编号')
  })
  it('reads and confirms a customer default subject', async () => {
    vi.mocked(httpGet).mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
    await expect(getDefaultCustomerSubject()).resolves.toEqual({ subject_id: 12, status: 'succeeded', image_url: 'subjects/person.jpg' })
    vi.mocked(httpPost).mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    await expect(setDefaultCustomerSubject(13, 12)).resolves.toEqual({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    expect(httpPost).toHaveBeenCalledWith('/customer/subjects/13/default', { expected_default_subject_id: 12 }, undefined, undefined, { hideErrorToast: true })
  })
  it('uploads the selected photo and requests server-side default replacement', async () => {
    const subject = { subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'succeeded', appearance_gender: 'female', error_code: null, error_message: null }
    vi.mocked(uni.uploadFile).mockImplementation((options) => {
      options.success?.({ statusCode: 200, data: JSON.stringify({ ret: 200, data: subject }) })
      return {} as UniApp.UploadTask
    })
    await expect(uploadCustomerSubject('/tmp/person.jpg', true)).resolves.toEqual(subject)
    expect(uni.uploadFile).toHaveBeenCalledWith(expect.objectContaining({
      url: '/customer/subjects',
      filePath: '/tmp/person.jpg',
      name: 'file',
      formData: { apply_as_default_subject: 'true' },
    }))
  })
  it('sets a successfully analyzed subject as the profile default', async () => {
    vi.mocked(httpPost).mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    await expect(setProfileDefaultCustomerSubject(13, 12)).resolves.toEqual({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
    expect(httpPost).toHaveBeenCalledWith('/customer/subjects/13/profile-default', { expected_default_subject_id: 12 }, undefined, undefined, { hideErrorToast: true })
  })
  it('rejects malformed subject uploads and validates the retry response', async () => {
    vi.mocked(uni.uploadFile).mockImplementation((options) => {
      options.success?.({ statusCode: 200, data: JSON.stringify({ ret: 200, data: { subject_id: 13 } }) })
      return {} as UniApp.UploadTask
    })
    await expect(uploadCustomerSubject('/tmp/person.jpg')).rejects.toThrow('主体分析结果')
    vi.mocked(httpPost).mockResolvedValueOnce({
      subject_id: 13,
      subject_analysis_task_id: 16,
      image_url: 'subjects/new.jpg',
      status: 'succeeded',
      appearance_gender: 'unknown',
      error_code: null,
      error_message: null,
    })
    await expect(retryCustomerSubject(13)).resolves.toMatchObject({ subject_id: 13, subject_analysis_task_id: 16, appearance_gender: 'unknown' })
  })
  it('reads a pending subject for polling', async () => {
    const subject = { subject_id: 13, subject_analysis_task_id: 15, image_url: 'subjects/new.jpg', status: 'processing', appearance_gender: null, error_code: null, error_message: null }
    vi.mocked(httpGet).mockResolvedValueOnce(subject)
    await expect(getCustomerSubject(13)).resolves.toEqual(subject)
    expect(httpGet).toHaveBeenCalledWith('/customer/subjects/13', undefined, undefined, { hideErrorToast: true })
  })
  it('records a dismissed binding prompt', async () => {
    vi.mocked(httpPost).mockResolvedValueOnce({ task_id: 7, binding_status: 'dismissed' })
    await expect(dismissTryOnBinding(7)).resolves.toBeUndefined()
    expect(httpPost).toHaveBeenCalledWith('/customer/try-on/tasks/7/dismiss-binding', {}, undefined, undefined, { hideErrorToast: true })
  })
})
