import { flushPromises, mount } from '@vue/test-utils'
import { computed, reactive, ref, watch } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  loggedIn: null as { value: boolean } | null,
  hooks: {} as Record<string, () => void>,
  getGarmentTaxonomy: vi.fn(),
  getWardrobeItems: vi.fn(),
  isValidRecognitionScope: vi.fn(),
  clearRecognitionImagesExcept: vi.fn(),
  fetchPrivateImage: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.getGarmentTaxonomy }))
vi.mock('@/api/wardrobe', () => ({
  getWardrobeItems: mocks.getWardrobeItems,
  isValidRecognitionScope: mocks.isValidRecognitionScope,
  clearRecognitionImagesExcept: mocks.clearRecognitionImagesExcept,
}))
vi.mock('@/api/images', () => ({ fetchPrivateImage: mocks.fetchPrivateImage }))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: { id: '10', name: '示例门店' } }),
  useTokenStore: () => ({ updateNowTime: () => ({ hasLogin: mocks.loggedIn?.value ?? false }) }),
  useUserStore: () => ({ userInfo: { userId: 7 } }),
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('reactive', reactive)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onShow', 'onReachBottom', 'onPullDownRefresh'])
  vi.stubGlobal(name, (callback: () => void) => { mocks.hooks[name] = callback })

const taxonomy = {
  version: null,
  categories: [{ id: 3, code: 'tops', label: '上衣', subcategories: [] }],
  colors: [{ id: 5, code: 'blue', label: '蓝色' }],
  patterns: [],
  seasons: [{ id: 6, code: 'summer', label: '夏季' }],
  occasions: [{ id: 8, code: 'daily', label: '日常' }],
}

function item(id: number, source: 'manual' | 'store_product' = 'manual') {
  return {
    id,
    image_ref: `private/${id}`,
    recognition_task_id: null,
    taxonomy_version_id: null,
    category: 'tops',
    category_id: 3,
    category_label: '上衣',
    subcategory: 'shirt',
    subcategory_id: null,
    subcategory_label: '衬衫',
    color: 'blue',
    color_id: 5,
    color_label: '蓝色',
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    seasons: ['summer'],
    season_ids: [6],
    season_labels: ['夏季'],
    occasions: ['daily'],
    occasion_ids: [8],
    occasion_labels: ['日常'],
    gender: null,
    top_role: null,
    source,
    size: null,
    brand: null,
    price: source === 'store_product' ? 199 : null,
    sale_status: source === 'store_product' ? 'available' : null,
    notes: null,
    created_at: null,
    updated_at: null,
  }
}

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'wd-search': { props: ['modelValue'], template: '<input :value="modelValue" />' },
        'wd-empty': { props: ['tip'], template: '<div>{{ tip }}</div>' },
        'wd-button': { props: ['disabled'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
      },
    },
  })
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.loggedIn = ref(true)
  mocks.hooks = {}
  Object.assign(uni, { stopPullDownRefresh: vi.fn() })
  mocks.getGarmentTaxonomy.mockResolvedValue(taxonomy)
  mocks.getWardrobeItems.mockResolvedValue({ current_page: 1, last_page: 1, per_page: 20, total: 0, data: [] })
  mocks.isValidRecognitionScope.mockReturnValue(true)
  mocks.fetchPrivateImage.mockResolvedValue('blob:private-image')
  mocks.requireBusinessAccess.mockReturnValue(true)
})

afterEach(() => vi.restoreAllMocks())

describe('employee wardrobe list', () => {
  it('requests real pages, appends the next page, and opens the selected item detail', async () => {
    mocks.getWardrobeItems
      .mockResolvedValueOnce({ current_page: 1, last_page: 2, per_page: 20, total: 21, data: [item(1)] })
      .mockResolvedValueOnce({ current_page: 2, last_page: 2, per_page: 20, total: 21, data: [item(2)] })
    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getWardrobeItems).toHaveBeenNthCalledWith(1, { current_page: 1, per_page: 20 })
    expect(wrapper.text()).toContain('共 21 件')
    mocks.hooks.onReachBottom()
    await flushPromises()
    expect(mocks.getWardrobeItems).toHaveBeenNthCalledWith(2, { current_page: 2, per_page: 20 })
    expect(wrapper.findAll('.piece')).toHaveLength(2)

    await wrapper.findAll('.piece')[1].trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/wardrobe/detail?id=2' })
    wrapper.unmount()
  })

  it('shows price and sale status only for store product candidates and loads private images', async () => {
    mocks.getWardrobeItems.mockResolvedValue({
      current_page: 1,
      last_page: 1,
      per_page: 20,
      total: 2,
      data: [item(1), item(2, 'store_product')],
    })
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('¥199 · 可售')
    expect(wrapper.findAll('.price')).toHaveLength(1)
    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('private/1')
    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('private/2')
    wrapper.unmount()
  })

  it('visitor only sees the guest prompt and skips authenticated taxonomy and wardrobe requests', async () => {
    mocks.loggedIn!.value = false
    const wrapper = openPage()
    await flushPromises()

    expect(mocks.getGarmentTaxonomy).not.toHaveBeenCalled()
    expect(mocks.getWardrobeItems).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('登录后查看门店衣物')
    expect(wrapper.text()).toContain('浏览模式不会展示门店私有衣物')
    wrapper.unmount()
  })

  it('sends selected taxonomy filters to the server and exposes access and network states', async () => {
    const wrapper = openPage()
    await flushPromises()
    const button = (text: string) => wrapper.findAll('button').find(node => node.text() === text)!
    expect(wrapper.text()).not.toContain('来源')
    await button('上衣').trigger('click')
    await flushPromises()
    expect(mocks.getWardrobeItems).toHaveBeenLastCalledWith({ current_page: 1, per_page: 20, category_id: 3 })

    mocks.getWardrobeItems.mockRejectedValueOnce(new Error('offline'))
    await button('全部分类').trigger('click')
    await flushPromises()
    expect(mocks.getWardrobeItems).toHaveBeenLastCalledWith({ current_page: 1, per_page: 20 })
    expect(wrapper.text()).toContain('衣物列表加载失败')
    wrapper.unmount()

    mocks.isValidRecognitionScope.mockReturnValue(false)
    const restricted = openPage()
    await flushPromises()
    expect(restricted.text()).toContain('当前账号无权查看此门店')
    restricted.unmount()
  })
})
