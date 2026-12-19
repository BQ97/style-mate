import { flushPromises, mount } from '@vue/test-utils'
import { ref } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './detail.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  clearRecognitionImagesExcept: vi.fn(),
  deleteWardrobeItem: vi.fn(),
  getWardrobeItem: vi.fn(),
  isSameRecognitionScope: vi.fn(),
  fetchPrivateImage: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/wardrobe', () => ({
  clearRecognitionImagesExcept: mocks.clearRecognitionImagesExcept,
  deleteWardrobeItem: mocks.deleteWardrobeItem,
  getWardrobeItem: mocks.getWardrobeItem,
  isSameRecognitionScope: mocks.isSameRecognitionScope,
}))
vi.mock('@/api/images', () => ({ fetchPrivateImage: mocks.fetchPrivateImage }))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: { id: '2' } }),
  useTokenStore: () => ({ updateNowTime: () => ({ hasLogin: true }) }),
  useUserStore: () => ({ userInfo: { userId: 1 } }),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide'])
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => { mocks.hooks[name] = callback })

function garment(source: 'manual' | 'store_product' = 'manual') {
  return {
    id: 31,
    image_ref: 'private/garment.png',
    recognition_task_id: null,
    taxonomy_version_id: null,
    category: 'tops',
    category_id: 1,
    category_label: '上衣',
    subcategory: 'shirt',
    subcategory_id: 2,
    subcategory_label: '衬衫',
    color: 'blue',
    color_id: 3,
    color_label: '蓝色',
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    seasons: ['summer'],
    season_ids: [4],
    season_labels: ['夏季'],
    occasions: ['daily'],
    occasion_ids: [5],
    occasion_labels: ['日常'],
    gender: 'unisex',
    top_role: 'both',
    source,
    size: 'M',
    brand: 'Style Mate',
    price: source === 'store_product' ? 199 : null,
    sale_status: source === 'store_product' ? 'available' : null,
    notes: '轻薄面料',
    created_at: null,
    updated_at: null,
  }
}

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'wd-button': { template: '<button :disabled="$attrs.disabled" @click="$emit(\'click\')"><slot /></button>' },
      },
    },
  })
  mocks.hooks.onLoad({ id: '31' })
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.isSameRecognitionScope.mockReturnValue(true)
  mocks.getWardrobeItem.mockResolvedValue({ garment: garment() })
  mocks.fetchPrivateImage.mockResolvedValue('blob:private-image')
})

afterEach(() => vi.restoreAllMocks())

describe('employee wardrobe detail', () => {
  it('shows garment attributes and source-specific product price and sale status', async () => {
    mocks.getWardrobeItem.mockResolvedValueOnce({ garment: garment('store_product') })
    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getWardrobeItem).toHaveBeenCalledWith(31)
    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('private/garment.png')
    expect(wrapper.text()).toContain('适用性别')
    expect(wrapper.text()).toContain('男女皆可')
    expect(wrapper.text()).toContain('内搭/外套皆可')
    expect(wrapper.text()).toContain('门店商品候选')
    expect(wrapper.text()).toContain('¥199')
    expect(wrapper.text()).toContain('可售')
    expect(wrapper.find('.photo-image').exists()).toBe(true)
    wrapper.unmount()

    const manual = openPage()
    await flushPromises()
    expect(manual.text()).toContain('手动录入')
    expect(manual.text()).not.toContain('价格')
    expect(manual.text()).not.toContain('可售状态')
    manual.unmount()
  })

  it('shows unavailable private image and missing applicability as explicit states', async () => {
    mocks.getWardrobeItem.mockResolvedValueOnce({ garment: { ...garment(), image_ref: null, gender: null, top_role: null } })
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('这件衣物没有照片')
    expect(wrapper.text()).toContain('未设置')
    expect(mocks.fetchPrivateImage).not.toHaveBeenCalled()
    wrapper.unmount()

    mocks.getWardrobeItem.mockResolvedValueOnce({ garment: garment() })
    mocks.fetchPrivateImage.mockRejectedValueOnce(new Error('private image unavailable'))
    const unavailable = openPage()
    await flushPromises()
    expect(unavailable.text()).toContain('私有图片暂时无法读取')
    unavailable.unmount()
  })

  it('routes to edit with the current garment id and no longer offers old manual outfit selection', async () => {
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('button')[0].trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/wardrobe/add?id=31' })
    expect(wrapper.text()).not.toContain('加入搭配')
    expect(uni.navigateTo).not.toHaveBeenCalledWith(expect.objectContaining({ url: expect.stringContaining('/pages/outfit/select') }))
    wrapper.unmount()
  })

  it('requires confirmation before deleting and returns to the list after success', async () => {
    vi.useFakeTimers()
    mocks.deleteWardrobeItem.mockResolvedValue({ garment_id: 31, deleted: true })
    const wrapper = openPage()
    await flushPromises()

    await wrapper.findAll('button')[1].trigger('click')
    expect(uni.showModal).toHaveBeenCalledWith(expect.objectContaining({
      title: '删除衣物',
      content: expect.stringContaining('已保存方案中的衣物快照不受影响'),
    }))
    expect(mocks.deleteWardrobeItem).not.toHaveBeenCalled()
    const modal = vi.mocked(uni.showModal).mock.calls.at(-1)?.[0]
    modal?.success?.({ confirm: true, cancel: false, errMsg: 'showModal:ok' })
    await flushPromises()

    expect(mocks.deleteWardrobeItem).toHaveBeenCalledWith(31)
    expect(uni.showToast).toHaveBeenCalledWith({ title: '衣物已删除', icon: 'success' })
    vi.runAllTimers()
    expect(uni.navigateBack).toHaveBeenCalled()
    wrapper.unmount()
    vi.useRealTimers()
  })

  it('does not delete after cancellation and reports a failed delete', async () => {
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('button')[1].trigger('click')
    vi.mocked(uni.showModal).mock.calls.at(-1)?.[0].success?.({ confirm: false, cancel: true, errMsg: 'showModal:ok' })
    await flushPromises()
    expect(mocks.deleteWardrobeItem).not.toHaveBeenCalled()

    await wrapper.findAll('button')[1].trigger('click')
    mocks.deleteWardrobeItem.mockRejectedValueOnce(new Error('forbidden'))
    vi.mocked(uni.showModal).mock.calls.at(-1)?.[0].success?.({ confirm: true, cancel: false, errMsg: 'showModal:ok' })
    await flushPromises()
    expect(uni.showToast).toHaveBeenCalledWith({ title: '删除失败，请重试', icon: 'none' })
    wrapper.unmount()
  })

  it('shows explicit states for missing and cross-store access failures', async () => {
    mocks.getWardrobeItem.mockRejectedValueOnce({ statusCode: 404 })
    const missing = openPage()
    await flushPromises()
    expect(missing.text()).toContain('衣物不存在或已删除')
    missing.unmount()

    mocks.getWardrobeItem.mockRejectedValueOnce({ statusCode: 403 })
    const forbidden = openPage()
    await flushPromises()
    expect(forbidden.text()).toContain('当前账号无权查看此门店衣物')
    forbidden.unmount()
  })
})
