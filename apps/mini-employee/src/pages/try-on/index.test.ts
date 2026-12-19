import { flushPromises, mount } from '@vue/test-utils'
import { computed, reactive, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  savedOutfit: vi.fn(),
  listStoreGarments: vi.fn(),
  createTryOnTask: vi.fn(),
  getTryOnTask: vi.fn(),
  listTryOnTasks: vi.fn(),
  uploadSubjectPhoto: vi.fn(),
  getSubjectPhoto: vi.fn(),
  retrySubjectPhoto: vi.fn(),
  fetchPrivateImage: vi.fn(),
  requireBusinessAccess: vi.fn(),
  getOutfitSessionSnapshot: vi.fn(),
  readOutfitTryOnRecovery: vi.fn(),
  writeOutfitTryOnRecovery: vi.fn(),
  clearOutfitTryOnRecovery: vi.fn(),
}))

vi.mock('@/api/saved-outfits', () => ({ savedOutfit: mocks.savedOutfit }))
vi.mock('@/api/outfit', () => ({ listStoreGarments: mocks.listStoreGarments }))
vi.mock('@/api/try-on', () => ({
  createTryOnTask: mocks.createTryOnTask,
  getTryOnTask: mocks.getTryOnTask,
  listTryOnTasks: mocks.listTryOnTasks,
}))
vi.mock('@/api/images', () => ({
  uploadSubjectPhoto: mocks.uploadSubjectPhoto,
  getSubjectPhoto: mocks.getSubjectPhoto,
  retrySubjectPhoto: mocks.retrySubjectPhoto,
  fetchPrivateImage: mocks.fetchPrivateImage,
}))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('@/pages/outfit/session', () => ({
  getOutfitSessionSnapshot: mocks.getOutfitSessionSnapshot,
  readOutfitTryOnRecovery: mocks.readOutfitTryOnRecovery,
  writeOutfitTryOnRecovery: mocks.writeOutfitTryOnRecovery,
  clearOutfitTryOnRecovery: mocks.clearOutfitTryOnRecovery,
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('reactive', reactive)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload']) {
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => {
    mocks.hooks[name] = callback
  })
}

const scope = { employeeId: 1, storeId: 2, accessToken: 'token' }
const detail = {
  outfit: {
    id: 3,
    status: 'saved' as const,
    title: '通勤方案',
    summary: '通勤简约',
    description: '上衣与长裤的清爽组合',
    conditions: null,
    plan_gender: 'male' as const,
    mannequin_image_ref: null,
    favorited: false,
    store_id: 2,
    service_id: null,
  },
  items: [
    { garment_id: 4, position: 1, item_snapshot: { id: 4, image_ref: 'garments/a.jpg', category: 'tops', source: 'manual', gender: 'male', top_role: 'base' } },
  ],
}
const subjectSucceeded = {
  subject_id: 13,
  subject_analysis_task_id: 15,
  image_url: 'subjects/new.jpg',
  status: 'succeeded' as const,
  appearance_gender: 'female' as const,
  error_code: null,
  error_message: null,
}
const taskSucceeded = {
  task_id: 7,
  status: 'succeeded' as const,
  is_simulated: false as const,
  subject_id: 13,
  binding_status: 'not_applicable' as const,
  outfit_id: 3,
  outfit: null,
  result: { image_ref: 'results/a.jpg' },
  error_code: null,
  error_message: null,
}
const taskPending = {
  task_id: 7,
  status: 'pending' as const,
  is_simulated: false as const,
  subject_id: 13,
  binding_status: 'not_applicable' as const,
  outfit_id: 3,
  outfit: null,
  result: null,
  error_code: null,
  error_message: null,
}
const options = {
  global: {
    stubs: {
      'scroll-view': { template: '<div><slot /></div>' },
      'GarmentImage': {
        name: 'GarmentImage',
        props: ['path', 'previewPaths', 'previewDisabled'],
        template: '<div class="garment-image-stub" :data-path="path" />',
      },
      'wd-button': {
        props: ['disabled'],
        template: '<button :disabled="disabled ? true : null" @click="$emit(\'click\')"><slot /></button>',
      },
      'wd-loading': {
        props: ['text'],
        template: '<div data-test="loading">{{ text }}</div>',
      },
    },
  },
}

function openPage(query: Record<string, string> = { outfit_id: '3' }) {
  const wrapper = mount(Page, options)
  mocks.hooks.onLoad?.(query)
  mocks.hooks.onShow?.()
  return wrapper
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find(item => item.text().includes(text))!
}

function choosePhoto(path = '/tmp/person.jpg') {
  vi.mocked(uni.chooseMedia).mockImplementationOnce((config: any) => {
    config.success?.({
      type: 'image',
      tempFiles: [{ tempFilePath: path, size: 10, fileType: 'image', duration: 0, height: 1, width: 1, thumbTempFilePath: '' }],
      errMsg: 'chooseMedia:ok',
    })
  })
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.getOutfitSessionSnapshot.mockReturnValue(scope)
  mocks.readOutfitTryOnRecovery.mockReturnValue(0)
  mocks.savedOutfit.mockResolvedValue(detail)
  mocks.listStoreGarments.mockResolvedValue({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 4,
    data: [
      { id: 11, store_id: 2, image_ref: 'garments/11.png', category: 'tops', category_label: '上衣', color_label: '黑色' },
      { id: 12, store_id: 2, image_ref: 'garments/12.png', category: 'tops', category_label: '上衣', color_label: '白色' },
      { id: 13, store_id: 2, image_ref: 'garments/13.png', category: 'bottoms', category_label: '裤装', color_label: '蓝色' },
      { id: 14, store_id: 2, image_ref: 'garments/14.png', category: 'accessories', category_label: '配饰', color_label: '棕色' },
      { id: 15, store_id: 2, image_ref: 'garments/15.png', category: 'tops', category_label: '上衣', color_label: '灰色' },
    ],
  })
  mocks.listTryOnTasks.mockResolvedValue({ data: [], lastPage: 1 })
  mocks.uploadSubjectPhoto.mockResolvedValue(subjectSucceeded)
  mocks.getSubjectPhoto.mockResolvedValue(subjectSucceeded)
  mocks.retrySubjectPhoto.mockResolvedValue(subjectSucceeded)
  mocks.createTryOnTask.mockResolvedValue(7)
  mocks.getTryOnTask.mockResolvedValue(taskSucceeded)
  mocks.fetchPrivateImage.mockResolvedValue('https://example.test/storage/results/a.jpg')
  Object.assign(uni, {
    chooseMedia: vi.fn(),
    previewImage: vi.fn(),
    showModal: vi.fn(),
    showToast: vi.fn(),
    getStorageSync: vi.fn().mockReturnValue(null),
    setStorageSync: vi.fn(),
    removeStorageSync: vi.fn(),
  })
})

afterEach(() => {
  mocks.hooks.onUnload?.()
  vi.useRealTimers()
})

describe('employee scheme try-on page', () => {
  it('loads scheme, analyzes current photo, waits for manual one-click submit and shows result', async () => {
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.find('.scheme-card').text()).toContain('通勤简约')
    expect(wrapper.find('.scheme-card').text()).toContain('上衣与长裤的清爽组合')
    expect(wrapper.text()).not.toContain('已绑定默认本人照片')
    expect(wrapper.text()).not.toContain('设为默认')
    expect(wrapper.text()).not.toContain('每日免费额度')
    expect(wrapper.text()).not.toContain('本人发起的任务')
    expect(wrapper.text()).toContain('请上传本次顾客本人照片')
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()

    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledWith('/tmp/person.jpg')
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(true)
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeUndefined()

    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    await flushPromises()
    expect(mocks.createTryOnTask).toHaveBeenCalledTimes(1)
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 13, outfit_id: 3 })
    expect(mocks.writeOutfitTryOnRecovery).toHaveBeenCalledWith(scope, 3, 7)
    expect(mocks.getTryOnTask).toHaveBeenCalledWith(7, 3)
    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('results/a.jpg')
    expect(wrapper.text()).toContain('本方案真人试穿结果')
    expect(wrapper.find('.latest-result-image').attributes('src')).toBe('https://example.test/storage/results/a.jpg')
    expect(wrapper.text()).not.toContain('是否将新本人照片设为默认')
    wrapper.unmount()
  })

  it('blocks failed subject analysis and still does not auto submit after retry succeeds', async () => {
    mocks.uploadSubjectPhoto.mockResolvedValue({ ...subjectSucceeded, status: 'failed', subject_analysis_task_id: 15, error_code: 'analysis_failed', error_message: '分析未完成' })
    mocks.retrySubjectPhoto.mockResolvedValue({ ...subjectSucceeded, status: 'processing', subject_analysis_task_id: 16 })
    mocks.getSubjectPhoto.mockResolvedValue({ ...subjectSucceeded, subject_analysis_task_id: 16 })
    const wrapper = openPage()
    await flushPromises()
    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()

    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('分析未完成')
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    await button(wrapper, '重试本人照片分析').trigger('click')
    await flushPromises()
    expect(mocks.retrySubjectPhoto).toHaveBeenCalledWith(13)
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })

  it('restores a pending task, shows loading and polls until the result appears', async () => {
    vi.useFakeTimers()
    mocks.readOutfitTryOnRecovery.mockReturnValue(7)
    mocks.getTryOnTask.mockResolvedValueOnce(taskPending).mockResolvedValueOnce(taskPending).mockResolvedValueOnce(taskSucceeded)
    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getTryOnTask).toHaveBeenCalledWith(7, 3)
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('正在为您生成专属试穿效果')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    await flushPromises()
    expect(mocks.getTryOnTask).toHaveBeenCalledTimes(3)
    expect(wrapper.find('.latest-result-image').attributes('src')).toBe('https://example.test/storage/results/a.jpg')
    wrapper.unmount()
  })

  it('supports the secondary garment mode with store garments and a max of four', async () => {
    const wrapper = openPage({})
    await flushPromises()
    expect(wrapper.find('.garment-card').text()).toContain('选择试穿衣物（1–4 件）')
    const items = wrapper.findAll('.select-garment')
    expect(items.length).toBe(5)
    for (const item of items)
      await item.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('一次最多选择 4 件衣物')
    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    await button(wrapper, '一键试穿').trigger('click')
    await flushPromises()
    expect(mocks.createTryOnTask).toHaveBeenCalledWith({ subject_id: 13, garment_ids: [11, 12, 13, 14] })
    wrapper.unmount()
  })

  it('shows subject analysis loading, disables submit while pending/processing, and enables after succeeded', async () => {
    vi.useFakeTimers()
    mocks.uploadSubjectPhoto.mockResolvedValue({ ...subjectSucceeded, status: 'pending', subject_analysis_task_id: 21 })
    mocks.getSubjectPhoto
      .mockResolvedValueOnce({ ...subjectSucceeded, status: 'processing', subject_analysis_task_id: 21 })
      .mockResolvedValueOnce({ ...subjectSucceeded, status: 'succeeded', subject_analysis_task_id: 21 })
    const wrapper = openPage()
    await flushPromises()

    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('正在分析您的体型与主体特征')
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(wrapper.find('[data-test="loading"]').exists()).toBe(false)
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(true)
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeUndefined()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('ends loading on subject polling timeout, keeps submit disabled, and recovers by re-polling', async () => {
    vi.useFakeTimers()
    mocks.uploadSubjectPhoto.mockResolvedValue({ ...subjectSucceeded, status: 'pending', subject_analysis_task_id: 22 })
    mocks.getSubjectPhoto.mockResolvedValue({ ...subjectSucceeded, status: 'processing', subject_analysis_task_id: 22 })
    const wrapper = openPage()
    await flushPromises()

    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()

    for (let i = 0; i < 29; i += 1) {
      await vi.advanceTimersByTimeAsync(2000)
      await flushPromises()
    }

    expect(mocks.getSubjectPhoto).toHaveBeenCalledTimes(30)
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('主体分析超时')
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()

    mocks.getSubjectPhoto.mockResolvedValueOnce({ ...subjectSucceeded, status: 'succeeded', subject_analysis_task_id: 22 })
    await button(wrapper, '重试本人照片分析').trigger('click')
    await flushPromises()

    expect(mocks.retrySubjectPhoto).not.toHaveBeenCalled()
    expect(mocks.getSubjectPhoto).toHaveBeenCalledTimes(31)
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(true)
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })

  it('allows retrying subject upload failure without re-picking the photo', async () => {
    mocks.uploadSubjectPhoto
      .mockRejectedValueOnce(new Error('网络异常'))
      .mockResolvedValueOnce(subjectSucceeded)
    const wrapper = openPage()
    await flushPromises()

    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="loading"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('网络异常')
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()

    await button(wrapper, '重试本人照片分析').trigger('click')
    await flushPromises()

    expect(mocks.uploadSubjectPhoto).toHaveBeenCalledTimes(2)
    expect(mocks.uploadSubjectPhoto).toHaveBeenLastCalledWith('/tmp/person.jpg')
    expect(wrapper.find('.subject-photo-preview').exists()).toBe(true)
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })

  it('resets in-flight subject and ignores late responses when the store session changes', async () => {
    const reactiveScope = reactive({ ...scope })
    mocks.getOutfitSessionSnapshot.mockImplementation(() => reactiveScope)
    let resolveUpload: (value: typeof subjectSucceeded) => void = () => {}
    mocks.uploadSubjectPhoto.mockImplementationOnce(() => new Promise((resolve) => {
      resolveUpload = resolve
    }))
    const wrapper = openPage()
    await flushPromises()

    choosePhoto()
    await button(wrapper, '选择本人照片').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('正在分析您的体型与主体特征')

    reactiveScope.employeeId = 9
    reactiveScope.storeId = 8
    reactiveScope.accessToken = 'new-token'
    await flushPromises()

    resolveUpload(subjectSucceeded)
    await flushPromises()

    expect(wrapper.find('.subject-photo-preview').exists()).toBe(false)
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(false)
    expect(button(wrapper, '一键试穿').attributes('disabled')).toBeDefined()
    expect(mocks.createTryOnTask).not.toHaveBeenCalled()
    wrapper.unmount()
  })
})
