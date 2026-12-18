import { flushPromises, mount } from '@vue/test-utils'
import { computed, defineComponent, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './detail.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  scope: null as { value: { employeeId: number, storeId: number, accessToken: string } | null } | null,
  getOutfit: vi.fn(),
  getServiceDetail: vi.fn(),
  requireBusinessAccess: vi.fn(),
}))

vi.mock('@/api/outfit', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/api/outfit')>()
  return {
    ...actual,
    getOutfit: mocks.getOutfit,
    getServiceDetail: mocks.getServiceDetail,
  }
})

vi.mock('@/router/access', () => ({
  requireBusinessAccess: mocks.requireBusinessAccess,
}))

vi.mock('./session', async (importOriginal) => {
  const actual = await importOriginal<typeof import('./session')>()
  return {
    ...actual,
    getOutfitSessionSnapshot: () => mocks.scope?.value,
    getOutfitIdentityKey: () => '1:2:1',
    isSameOutfitSession: (expected: { employeeId: number, storeId: number, accessToken: string }) =>
      expected.employeeId === mocks.scope?.value?.employeeId
      && expected.storeId === mocks.scope?.value?.storeId
      && expected.accessToken === mocks.scope?.value?.accessToken,
  }
})

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnload']) {
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => {
    mocks.hooks[name] = callback
  })
}

const GarmentImageStub = defineComponent({
  name: 'GarmentImage',
  props: { path: { type: String, default: null } },
  template: '<div class="garment-image-stub" />',
})

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'GarmentImage': GarmentImageStub,
        'wd-button': { template: '<button><slot /></button>' },
      },
    },
  })
  mocks.hooks.onLoad({ id: '4' })
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.scope = ref({ employeeId: 1, storeId: 2, accessToken: 'token' })
  mocks.requireBusinessAccess.mockReturnValue(true)
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
})

describe('saved outfit detail presentation', () => {
  it('shows service endpoint failure without claiming that a share link exists', async () => {
    mocks.getOutfit.mockResolvedValue({
      outfit: {
        id: 4,
        store_id: 2,
        status: 'saved',
        title: '已保存方案',
        plan_gender: 'female',
        description: '文字方案仍可查看',
        service_id: 77,
        mannequin_image_ref: null,
      },
      items: [],
    })
    mocks.getServiceDetail.mockRejectedValueOnce({ statusCode: 501, message: '服务端暂未实现该接口' })

    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('文字方案仍可查看')
    expect(wrapper.text()).toContain('关联服务暂不可用')
    expect(wrapper.text()).not.toContain('创建并复制领取链接')
    expect(wrapper.text()).not.toContain('链接已复制')
    wrapper.unmount()
  })

  it('offers draft-only editing and keeps saved item snapshots as the displayed source', async () => {
    mocks.getOutfit.mockResolvedValue({
      outfit: {
        id: 4,
        store_id: 2,
        status: 'draft',
        title: '草稿方案',
        plan_gender: 'female',
        description: '草稿说明',
        conditions: null,
        service_id: null,
        mannequin_image_ref: 'private/old-render.png',
      },
      items: [{
        garment_id: 11,
        position: 0,
        item_snapshot: {
          id: 11,
          image_ref: 'private/snapshot.png',
          category: 'dresses',
          subcategory: 'dress',
          subcategory_label: '连衣裙快照',
          gender: 'female',
          top_role: null,
        },
      }],
    })
    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('连衣裙快照')
    expect(wrapper.text()).toContain('方案类型：女装')
    const image = wrapper.findComponent(GarmentImageStub)
    expect(image.props('path')).toBe('private/snapshot.png')
    expect(wrapper.text()).toContain('调整单品与条件')
    await wrapper.findAll('button').find(button => button.text().includes('调整单品与条件'))!.trigger('click')
    expect(uni.navigateTo).toHaveBeenCalledWith({ url: '/pages/outfit/editor?draftId=4' })
    wrapper.unmount()
  })

  it('shows snapshot original images and the actual wearing role', async () => {
    mocks.getOutfit.mockResolvedValue({
      outfit: {
        id: 4,
        store_id: 2,
        status: 'saved',
        title: '通勤方案',
        plan_gender: 'female',
        description: '四件套通勤方案',
        service_id: null,
        mannequin_image_ref: null,
      },
      items: [
        {
          garment_id: 11,
          position: 1,
          item_snapshot: {
            id: 11,
            image_ref: 'private/11.png',
            category: 'tops',
            subcategory: null,
            color: '黑色',
            pattern: null,
            gender: 'female',
            top_role: 'both',
          },
        },
        {
          garment_id: 12,
          position: 2,
          item_snapshot: {
            id: 12,
            image_ref: 'private/12.png',
            category: 'outerwear',
            subcategory: null,
            color: '米色',
            pattern: null,
            gender: 'female',
            top_role: 'outer',
          },
        },
        {
          garment_id: 13,
          position: 3,
          item_snapshot: {
            id: 13,
            image_ref: 'private/13.png',
            category: 'bottoms',
            subcategory: 'skirt',
            color: '黑色',
            pattern: null,
            gender: 'female',
            top_role: null,
          },
        },
        {
          garment_id: 14,
          position: 4,
          item_snapshot: {
            id: 14,
            image_ref: 'private/14.png',
            category: 'accessories',
            subcategory: 'stockings',
            color: '黑色',
            pattern: null,
            gender: 'female',
            top_role: null,
          },
        },
      ],
    })

    const wrapper = openPage()
    await flushPromises()

    expect(wrapper.text()).toContain('本次穿着角色：内搭')
    expect(wrapper.text()).toContain('本次穿着角色：外套')
    const images = wrapper.findAllComponents(GarmentImageStub)
    expect(images).toHaveLength(4)
    expect(images.map(image => image.props('path'))).toEqual([
      'private/11.png',
      'private/12.png',
      'private/13.png',
      'private/14.png',
    ])
  })
})
