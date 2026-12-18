import { flushPromises, mount } from '@vue/test-utils'
import { computed, reactive, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './add.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  clearRecognitionImagesExcept: vi.fn(),
  createRecognitionRecoveryRecord: vi.fn(),
  createRecognitionTask: vi.fn(),
  createWardrobeItem: vi.fn(),
  forgetRecognitionImage: vi.fn(),
  getRecognitionTask: vi.fn(),
  getRememberedRecognitionImage: vi.fn(),
  getWardrobeItem: vi.fn(),
  hasRequiredGarmentImage: vi.fn(),
  isRecognitionRecoveryRecord: vi.fn(),
  isSameRecognitionScope: vi.fn(),
  matchesRecognitionRecoveryScope: vi.fn(),
  rememberRecognitionImage: vi.fn(),
  updateWardrobeItem: vi.fn(),
  getGarmentTaxonomy: vi.fn(),
  fetchPrivateImage: vi.fn(),
  compressImage: vi.fn(),
  uploadPrivateImage: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/wardrobe', () => mocks)
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.getGarmentTaxonomy }))
vi.mock('@/api/images', () => ({
  compressImage: mocks.compressImage,
  fetchPrivateImage: mocks.fetchPrivateImage,
  uploadPrivateImage: mocks.uploadPrivateImage,
}))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: { id: '2' } }),
  useTokenStore: () => ({ updateNowTime: () => ({ hasLogin: true }) }),
  useUserStore: () => ({ userInfo: { userId: 1 } }),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('reactive', reactive)
vi.stubGlobal('computed', computed)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload'])
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => { mocks.hooks[name] = callback })

const taxonomy = {
  categories: [{ id: 1, code: 'tops', label: '上衣', subcategories: [] }],
  colors: [],
  patterns: [],
  seasons: [],
  occasions: [],
}

const succeededTask = {
  task_id: 17,
  status: 'succeeded',
  is_simulated: false,
  result: {
    attributes: {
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
      gender: null,
      top_role: null,
      seasons: [],
      season_ids: [],
      season_labels: [],
      occasions: [],
      occasion_ids: [],
      occasion_labels: [],
      brand: null,
      size: null,
      price: null,
    },
    confidence: {},
    needs_review: false,
  },
  error_code: null,
  error_message: null,
}

function openPage(options: Record<string, string> = {}) {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'wd-button': { template: `<button :disabled="$attrs.disabled" @click="$emit('click')"><slot /></button>` },
        'wd-cell': true,
        'wd-input': true,
        'wd-picker': true,
      },
    },
  })
  mocks.hooks.onLoad(options)
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.isSameRecognitionScope.mockReturnValue(true)
  mocks.hasRequiredGarmentImage.mockReturnValue(true)
  mocks.isRecognitionRecoveryRecord.mockReturnValue(false)
  mocks.createRecognitionRecoveryRecord.mockReturnValue({ taskId: 17, employeeId: 1, branchId: '2' })
  mocks.getGarmentTaxonomy.mockResolvedValue(taxonomy)
  mocks.fetchPrivateImage.mockResolvedValue('https://example.test/private.png')
  mocks.compressImage.mockResolvedValue('/tmp/garment-compressed.png')
  mocks.uploadPrivateImage.mockResolvedValue({ url: 'private/garment.png' })
  mocks.createRecognitionTask.mockResolvedValue({ task_id: 17, status: 'succeeded', is_simulated: false })
  mocks.getRecognitionTask.mockResolvedValue(succeededTask)
  mocks.createWardrobeItem.mockResolvedValue({ id: 31 })
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

describe('wardrobe add recognition', () => {
  it.each(['pending', 'processing'] as const)('shows loading and blocks save while garment recognition is %s', async (status) => {
    mocks.createRecognitionTask.mockResolvedValue({ task_id: 17, status, is_simulated: false })
    mocks.getRecognitionTask.mockReturnValue(new Promise(() => {}))
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(wrapper.text()).toContain(status === 'pending' ? '识别任务排队中' : '正在识别衣物属性')
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    mocks.hooks.onHide?.()
    wrapper.unmount()
  })

  it('blocks save and hides remove action while photo upload is still in progress', async () => {
    let finishUpload: (value: { url: string }) => void = () => {}
    mocks.createRecognitionTask.mockResolvedValue({ task_id: 17, status: 'pending', is_simulated: false })
    mocks.uploadPrivateImage.mockImplementation(() => new Promise((resolve) => {
      finishUpload = resolve
    }))
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(wrapper.text()).toContain('正在上传图片并创建识别任务')
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    expect(wrapper.findAll('button').some(button => button.text().includes('移除照片'))).toBe(false)

    finishUpload({ url: 'private/garment.png' })
    await flushPromises()
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('识别任务排队中')
    mocks.hooks.onHide?.()
    wrapper.unmount()
  })

  it('automatically recognizes a selected photo and saves only after an explicit click', async () => {
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(mocks.compressImage).toHaveBeenCalledWith('/tmp/garment.png')
    expect(mocks.uploadPrivateImage).toHaveBeenCalledWith('/tmp/garment-compressed.png')
    expect(mocks.createRecognitionTask).toHaveBeenCalledWith('private/garment.png')
    expect(mocks.createWardrobeItem).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('检查识别建议')
    expect(wrapper.text()).not.toContain('开始识别')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(wrapper.find('.save-button').attributes('disabled')).toBeUndefined()

    await wrapper.findAll('button').find(item => item.text().includes('保存衣物'))!.trigger('click')
    await flushPromises()
    expect(mocks.createWardrobeItem).toHaveBeenCalledWith(expect.objectContaining({
      source: 'recognition',
      recognition_task_id: 17,
      image_ref: 'private/garment.png',
    }))
    wrapper.unmount()
  })

  it('keeps the selected image available for manual entry after recognition failure', async () => {
    mocks.createRecognitionTask.mockResolvedValueOnce({ task_id: 17, status: 'failed', is_simulated: false })
    mocks.getRecognitionTask.mockResolvedValueOnce({
      ...succeededTask,
      status: 'failed',
      result: null,
      error_message: '识别失败',
    })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(wrapper.text()).toContain('改为手动录入')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    await wrapper.findAll('button').find(item => item.text().includes('改为手动录入'))!.trigger('click')
    await flushPromises()
    expect(wrapper.findAll('.source-row text.selected').some(item => item.text() === '手动录入')).toBe(true)
    expect(mocks.createWardrobeItem).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('restores a recoverable task and its private image reference', async () => {
    mocks.isRecognitionRecoveryRecord.mockReturnValue(true)
    mocks.matchesRecognitionRecoveryScope.mockReturnValue(true)
    mocks.getRememberedRecognitionImage.mockReturnValue('private/garment.png')
    vi.mocked(uni.getStorageSync).mockReturnValue({ taskId: 17, employeeId: 1, branchId: '2' })

    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getRecognitionTask).toHaveBeenCalledWith(17)
    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('private/garment.png')
    expect(mocks.createRecognitionTask).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('检查识别建议')
    wrapper.unmount()
  })

  it('retries upload and task creation without requiring manual entry', async () => {
    mocks.uploadPrivateImage.mockRejectedValueOnce(new Error('网络中断')).mockResolvedValueOnce({ url: 'private/garment.png' })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(wrapper.text()).toContain('网络中断')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    await wrapper.findAll('button').find(item => item.text().includes('重新查询 / 重试识别'))!.trigger('click')
    await flushPromises()

    expect(mocks.uploadPrivateImage).toHaveBeenCalledTimes(2)
    expect(mocks.createRecognitionTask).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('检查识别建议')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    wrapper.unmount()
  })

  it('does not upload when compression fails and recovers on retry', async () => {
    mocks.compressImage.mockRejectedValueOnce(new Error('图片压缩失败，请重试')).mockResolvedValueOnce('/tmp/garment-compressed.png')
    const wrapper = openPage()
    await flushPromises()
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    expect(wrapper.text()).toContain('图片压缩失败')
    expect(mocks.uploadPrivateImage).not.toHaveBeenCalled()
    expect(wrapper.find('.save-button').attributes('disabled')).toBeDefined()
    await wrapper.findAll('button').find(item => item.text().includes('重新查询 / 重试识别'))!.trigger('click')
    await flushPromises()

    expect(mocks.compressImage).toHaveBeenCalledTimes(2)
    expect(mocks.uploadPrivateImage).toHaveBeenCalledWith('/tmp/garment-compressed.png')
    expect(wrapper.text()).toContain('检查识别建议')
    wrapper.unmount()
  })

  it('shows remove photo only after upload and clears the retained photo', async () => {
    const wrapper = openPage()
    await flushPromises()
    expect(wrapper.find('.photo-card').exists()).toBe(true)
    expect(wrapper.find('.photo-card').text()).toContain('添加衣物照片')
    expect(wrapper.findAll('button').some(item => item.text().includes('移除照片'))).toBe(false)
    await wrapper.find('.photo-card').trigger('click')
    vi.mocked(uni.chooseImage).mock.calls[0][0].success?.({ tempFilePaths: ['/tmp/garment.png'], tempFiles: [], errMsg: '' })
    await flushPromises()

    const remove = wrapper.findAll('button').find(item => item.text().includes('移除照片'))
    expect(remove).toBeDefined()
    expect(wrapper.find('.preview-image').exists()).toBe(true)
    await remove!.trigger('click')
    await flushPromises()
    expect(wrapper.findAll('button').some(item => item.text().includes('移除照片'))).toBe(false)
    expect(wrapper.find('.preview-image').exists()).toBe(false)
    wrapper.unmount()
  })

  it('loads an authorized garment and submits only editable fields on update', async () => {
    mocks.getWardrobeItem.mockResolvedValue({
      garment: {
        id: 41,
        image_ref: 'private/existing.png',
        category_id: 1,
        category: 'tops',
        subcategory_id: null,
        color_id: null,
        secondary_color_id: null,
        pattern_id: null,
        gender: 'unisex',
        top_role: 'base',
        season_ids: [],
        occasion_ids: [],
        source: 'manual',
        brand: 'Example',
        size: 'M',
        price: null,
        sale_status: null,
        notes: 'Before edit',
      },
    })
    const wrapper = openPage({ id: '41' })
    await flushPromises()

    expect(mocks.getWardrobeItem).toHaveBeenCalledWith(41)
    expect(wrapper.text()).toContain('编辑门店衣物')
    await wrapper.findAll('button').find(item => item.text().includes('保存衣物'))!.trigger('click')
    await flushPromises()

    expect(mocks.updateWardrobeItem).toHaveBeenCalledWith(41, {
      image_ref: 'private/existing.png',
      category_id: 1,
      subcategory_id: null,
      color_id: null,
      secondary_color_id: null,
      pattern_id: null,
      gender: 'unisex',
      top_role: 'base',
      season_ids: [],
      occasion_ids: [],
      brand: 'Example',
      size: 'M',
      notes: 'Before edit',
    })
    expect(mocks.createWardrobeItem).not.toHaveBeenCalled()
    wrapper.unmount()
  })
})
