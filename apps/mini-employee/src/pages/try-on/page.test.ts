import { flushPromises, mount } from '@vue/test-utils'
import { computed, nextTick, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  scope: null as { value: { employeeId: number, storeId: number, accessToken: string } | null } | null,
  listOutfits: vi.fn(),
  getOutfit: vi.fn(),
  listStoreGarments: vi.fn(),
  listTryOnTasks: vi.fn(),
  getTryOnTask: vi.fn(),
  createTryOnTask: vi.fn(),
  deleteTryOnTask: vi.fn(),
  fetchPrivateImage: vi.fn(),
  uploadSubjectPhoto: vi.fn(),
  getSubjectPhoto: vi.fn(),
  retrySubjectPhoto: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))
vi.mock('@/api/outfit', () => mocks)
vi.mock('@/api/try-on', () => mocks)
vi.mock('@/api/images', () => mocks)
vi.mock('@/router/access', () => mocks)
vi.mock('@/pages/outfit/session', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/pages/outfit/session')>()
  return {
    ...actual,
    getOutfitSessionSnapshot: () => mocks.scope?.value,
    isSameOutfitSession: (scope: { employeeId: number, storeId: number, accessToken: string }) =>
      scope.employeeId === mocks.scope?.value?.employeeId
      && scope.storeId === mocks.scope?.value?.storeId
      && scope.accessToken === mocks.scope?.value?.accessToken,
  }
})

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload'])
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => { mocks.hooks[name] = callback })

const page = { current_page: 1, last_page: 1, data: [] }
const pending = { task_id: 8, status: 'pending', is_simulated: false, outfit_id: null, result: null, error_code: null, error_message: null }

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: { 'wd-button': { template: `<button :disabled="$attrs.disabled" @click="$emit('click')"><slot /></button>` } },
    },
  })
  mocks.hooks.onLoad({})
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.scope = ref({ employeeId: 1, storeId: 2, accessToken: 'token' })
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.listOutfits.mockResolvedValue(page)
  mocks.listStoreGarments.mockResolvedValue(page)
  mocks.listTryOnTasks.mockResolvedValue(page)
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

afterEach(() => vi.useRealTimers())

describe('try-on creation and history', () => {
  it('shows photo consent, provider, visibility, and deletion notice before photo selection', async () => {
    const wrapper = openPage()
    await flushPromises()
    const privacyCard = wrapper.findAll('.card').find(card => card.text().includes('本人照片与隐私'))

    expect(privacyCard).toBeDefined()
    expect(privacyCard!.text()).toContain('主动提供本人照片并明确授权后使用')
    expect(privacyCard!.text()).toContain('发送给图片供应商')
    expect(privacyCard!.text()).toContain('持有图片直链的人无需登录即可访问')
    expect(privacyCard!.text()).toContain('删除任务不会自动删除上传原图')
    expect(privacyCard!.element.innerHTML.indexOf('删除任务不会自动删除上传原图'))
      .toBeLessThan(privacyCard!.element.innerHTML.indexOf('选择本人照片'))
    wrapper.unmount()
  })

  it('uploads the selected photo and creates a real task for the chosen outfit', async () => {
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'succeeded',
      appearance_gender: 'male',
      error_code: null,
      error_message: null,
    })
    mocks.createTryOnTask.mockResolvedValue(8)
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('✓ 真实方案')
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    const choose = vi.mocked(uni.chooseImage).mock.calls[0][0]
    choose.success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await flushPromises()
    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledWith('/tmp/person.png')
    expect(wrapper.text()).toContain('照片外观候选：男')
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 21, outfit_id: 4 })
    expect(mocks.getTryOnTask).toHaveBeenCalledWith(8)
    wrapper.unmount()
  })

  it('submits exactly one current-photo subject analysis and a garment-only try-on payload', async () => {
    mocks.listStoreGarments.mockResolvedValue({
      ...page,
      data: [{ id: 15, store_id: 2, category: 'tops', image_ref: 'private/top.png' }],
    })
    mocks.fetchPrivateImage.mockResolvedValue('data:image/png;base64,garment')
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person-current.png',
      subject_id: 41,
      subject_analysis_task_id: 42,
      status: 'succeeded',
      appearance_gender: 'unknown',
      error_code: null,
      error_message: null,
    })
    mocks.createTryOnTask.mockResolvedValue(8)
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('.mode-row text')[1].trigger('click')
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls.at(-1)?.[0].success?.({
      tempFilePaths: ['/tmp/current-consumer-photo.png'],
      tempFiles: [],
      errMsg: '',
    })
    await flushPromises()

    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledTimes(1)
    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledWith('/tmp/current-consumer-photo.png')
    expect(mocks.createTryOnTask).toHaveBeenCalledTimes(1)
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 41, garment_ids: [15] })
    expect(mocks.createTryOnTask.mock.calls[0][0]).not.toHaveProperty('outfit_id')
    wrapper.unmount()
  })

  it('locks the successful subject against duplicate try-on submissions', async () => {
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'succeeded',
      appearance_gender: 'male',
      error_code: null,
      error_message: null,
    })
    let finishCreate: (id: number) => void = () => {}
    mocks.createTryOnTask.mockImplementation(() => new Promise(resolve => finishCreate = resolve))
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls.at(-1)?.[0].success?.({
      tempFilePaths: ['/tmp/person.png'],
      tempFiles: [],
      errMsg: '',
    })
    await flushPromises()

    const submit = wrapper.findAll('button').find(item => item.text().includes('正在创建试穿任务'))!
    expect((submit.element as HTMLButtonElement).disabled).toBe(true)
    await submit.trigger('click')
    expect(mocks.createTryOnTask).toHaveBeenCalledTimes(1)
    finishCreate(8)
    mocks.getTryOnTask.mockResolvedValue(pending)
    await flushPromises()
    wrapper.unmount()
  })

  it('queries a pending subject analysis and submits the try-on only after success', async () => {
    vi.useFakeTimers()
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'pending',
      appearance_gender: null,
      error_code: null,
      error_message: null,
    })
    mocks.getSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'succeeded',
      appearance_gender: 'female',
      error_code: null,
      error_message: null,
    })
    mocks.createTryOnTask.mockResolvedValue(8)
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await flushPromises()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    expect((wrapper.findAll('button').find(item => item.text().includes('开始试穿'))!.element as HTMLButtonElement).disabled).toBe(true)

    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(mocks.getSubjectPhoto).toHaveBeenCalledWith(21)
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(mocks.createTryOnTask).toHaveBeenCalledTimes(1)
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 21, outfit_id: 4 })
    expect((wrapper.findAll('button').find(item => item.text().includes('开始试穿'))!.element as HTMLButtonElement).disabled).toBe(true)
    wrapper.unmount()
  })

  it('reuses the photo subject after a successful subject-analysis retry', async () => {
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'failed',
      error_code: 'analysis_failed',
      error_message: '主体分析失败',
    })
    mocks.retrySubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 23,
      status: 'succeeded',
      appearance_gender: 'unknown',
      error_code: null,
      error_message: null,
    })
    mocks.createTryOnTask.mockResolvedValue(8)
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await flushPromises()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect((wrapper.findAll('button').find(item => item.text().includes('开始试穿'))!.element as HTMLButtonElement).disabled).toBe(true)

    await wrapper.findAll('button').find(item => item.text().includes('重试主体分析'))!.trigger('click')
    await flushPromises()

    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledTimes(1)
    expect(mocks.retrySubjectPhoto).toHaveBeenCalledWith(21)
    expect(wrapper.text()).toContain('照片外观候选：无法判断')
    expect(mocks.createTryOnTask).toHaveBeenCalledTimes(1)
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 21, outfit_id: 4 })
    wrapper.unmount()
  })

  it('ends subject loading and blocks submission when analysis times out', async () => {
    vi.useFakeTimers()
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    mocks.uploadSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'pending',
      appearance_gender: null,
      error_code: null,
      error_message: null,
    })
    mocks.getSubjectPhoto.mockResolvedValue({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'pending',
      appearance_gender: null,
      error_code: null,
      error_message: null,
    })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    await vi.advanceTimersByTimeAsync(366000)
    await flushPromises()
    expect(wrapper.text()).toContain('主体分析等待超时')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect((wrapper.findAll('button').find(item => item.text().includes('开始试穿'))!.element as HTMLButtonElement).disabled).toBe(true)
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('uploads a new subject when retrying a try-on request after submission', async () => {
    mocks.listOutfits.mockResolvedValue({ ...page, data: [{ id: 4, title: '真实方案', status: 'saved', store_id: 2 }] })
    mocks.getOutfit.mockResolvedValue({
      outfit: { id: 4, title: '真实方案', status: 'saved', store_id: 2 },
      items: [{ garment_id: 9, item_snapshot: { image_ref: 'private' } }],
    })
    const successfulUpload = {
      image_url: 'uploads/person.png',
      subject_analysis_task_id: 22,
      status: 'succeeded',
      error_code: null,
      error_message: null,
    }
    mocks.uploadSubjectPhoto
      .mockResolvedValueOnce({ ...successfulUpload, subject_id: 21 })
      .mockResolvedValueOnce({ ...successfulUpload, subject_id: 23 })
    mocks.createTryOnTask.mockRejectedValueOnce(new Error('网络中断')).mockResolvedValueOnce(9)
    mocks.getTryOnTask.mockResolvedValue({ ...pending, task_id: 9 })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await nextTick()
    await flushPromises()
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[1][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledTimes(2)
    expect(mocks.createTryOnTask).toHaveBeenNthCalledWith(1, { subject_id: 21, outfit_id: 4 })
    expect(mocks.createTryOnTask).toHaveBeenNthCalledWith(2, { subject_id: 23, outfit_id: 4 })
    wrapper.unmount()
  })

  it('does not create a task if the store changes while the photo uploads', async () => {
    let resolve!: (value: unknown) => void
    mocks.listStoreGarments.mockResolvedValue({ ...page, data: [{ id: 1, store_id: 2, category: '衣物', image_ref: 'uploads/item.png' }] })
    mocks.fetchPrivateImage.mockResolvedValue('https://example.test/item.png')
    mocks.uploadSubjectPhoto.mockReturnValue(new Promise(done => resolve = done))
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('.mode-row text')[1].trigger('click')
    await flushPromises()
    await wrapper.find('.item').trigger('click')
    await wrapper.findAll('button').find(item => item.text().includes('选择本人照片'))!.trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/person.png'], tempFiles: [], errMsg: '' })
    mocks.scope!.value = { employeeId: 1, storeId: 3, accessToken: 'token' }
    resolve({
      image_url: 'uploads/person.png',
      subject_id: 21,
      subject_analysis_task_id: 22,
      status: 'succeeded',
      error_code: null,
      error_message: null,
    })
    await flushPromises()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('displays the returned result image for a completed task', async () => {
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    mocks.getTryOnTask.mockResolvedValue({ ...pending, status: 'succeeded', result: { image_ref: 'uploads/result.png' } })
    mocks.fetchPrivateImage.mockResolvedValue('https://example.test/storage/result.png')
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row text').trigger('click')
    await flushPromises()
    expect(wrapper.find('.result-image').attributes('src')).toBe('https://example.test/storage/result.png')
    wrapper.unmount()
  })

  it('rejects a late history response after an identity or store change', async () => {
    let resolve!: (value: unknown) => void
    mocks.listTryOnTasks.mockReturnValue(new Promise((done) => {
      resolve = done
    }))
    const wrapper = openPage()
    mocks.scope!.value = { employeeId: 3, storeId: 2, accessToken: 'other' }
    resolve({ ...page, data: [pending] })
    await flushPromises()
    expect(wrapper.text()).not.toContain('任务 #8')
    wrapper.unmount()
  })

  it('polls a selected task and stops when the page is hidden', async () => {
    vi.useFakeTimers()
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row text').trigger('click')
    await flushPromises()
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(2000)
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(2)
    mocks.hooks.onHide()
    await nextTick()
    await vi.advanceTimersByTimeAsync(4000)
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).not.toContain('任务 #8')
    wrapper.unmount()
  })

  it('restores the last selected task after the page is recreated', async () => {
    vi.mocked(uni.getStorageSync).mockReturnValue({
      version: 1,
      employeeId: 1,
      storeId: 2,
      taskId: 8,
    })
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getTryOnTask).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('任务 #8：排队中')
    expect(uni.setStorageSync).toHaveBeenCalledWith('outfit:v2:try-on-task:1:2', {
      version: 1,
      employeeId: 1,
      storeId: 2,
      taskId: 8,
    })
    wrapper.unmount()
  })

  it('reports a polling timeout without claiming the server task failed', async () => {
    vi.useFakeTimers()
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    mocks.getTryOnTask.mockResolvedValue(pending)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row text').trigger('click')
    await flushPromises()
    await vi.advanceTimersByTimeAsync(240000)
    expect(wrapper.text()).toContain('查询等待超时；任务可能仍在运行')
    expect(wrapper.text()).toContain('重新查询')
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(120)
    wrapper.unmount()
  })

  it('only allows four distinct current-store garments with image references', async () => {
    mocks.listStoreGarments.mockResolvedValue({
      ...page,
      data: [
        ...[1, 2, 3, 4, 5].map(id => ({ id, store_id: 2, category: `衣物${id}`, color: null, image_ref: `image${id}` })),
        { id: 6, store_id: 2, category: '缺图', image_ref: null },
        { id: 7, store_id: 3, category: '跨店', image_ref: 'private' },
      ],
    })
    mocks.fetchPrivateImage.mockResolvedValue('data:image/png;base64,abc')
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('.mode-row text')[1].trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('跨店')
    const items = wrapper.findAll('.item')
    for (const item of items.slice(0, 5))
      await item.trigger('click')
    expect(wrapper.text()).toContain('已选 4 / 4 件')
    expect(wrapper.text()).toContain('一次最多选择 4 件衣物')
    await items[0].trigger('click')
    await items[5].trigger('click')
    expect(wrapper.text()).toContain('此衣物没有原图')
    expect(wrapper.text()).toContain('已选 3 / 4 件')
    wrapper.unmount()
  })

  it('requires confirmation and does not delete after the employee or store changes', async () => {
    mocks.listTryOnTasks.mockResolvedValue({ ...page, data: [pending] })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row button').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]
    mocks.scope!.value = { employeeId: 1, storeId: 3, accessToken: 'token' }
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.deleteTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('deletes only after confirmation and refreshes the history', async () => {
    mocks.listTryOnTasks.mockResolvedValueOnce({ ...page, data: [pending] }).mockResolvedValueOnce(page)
    mocks.deleteTryOnTask.mockResolvedValue(undefined)
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.task-row button').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]
    modal.success?.({ confirm: true, cancel: false, errMsg: '' })
    await flushPromises()
    expect(mocks.deleteTryOnTask).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('暂无任务')
    wrapper.unmount()
  })
})
