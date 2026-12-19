import { flushPromises, mount } from '@vue/test-utils'
import { computed, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Detail from './detail.vue'
import List from './index.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, (value?: unknown) => void>,
  savedOutfits: vi.fn(),
  savedOutfit: vi.fn(),
  mannequinRender: vi.fn(),
  createMannequinRender: vi.fn(),
  getServiceDetail: vi.fn(),
  createServiceClaimLink: vi.fn(),
  revokeServiceClaimLink: vi.fn(),
  requireBusinessAccess: vi.fn(),
  getOutfitSessionSnapshot: vi.fn(),
  readMannequinTaskRecovery: vi.fn(),
  writeMannequinTaskRecovery: vi.fn(),
}))

vi.mock('@/api/saved-outfits', () => ({
  savedOutfits: mocks.savedOutfits,
  savedOutfit: mocks.savedOutfit,
  mannequinRender: mocks.mannequinRender,
  createMannequinRender: mocks.createMannequinRender,
}))
vi.mock('@/api/service', () => ({
  getServiceDetail: mocks.getServiceDetail,
  createServiceClaimLink: mocks.createServiceClaimLink,
  revokeServiceClaimLink: mocks.revokeServiceClaimLink,
}))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.requireBusinessAccess }))
vi.mock('./session', () => ({
  getOutfitSessionSnapshot: mocks.getOutfitSessionSnapshot,
  readMannequinTaskRecovery: mocks.readMannequinTaskRecovery,
  writeMannequinTaskRecovery: mocks.writeMannequinTaskRecovery,
}))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onLoad', 'onShow', 'onHide', 'onUnmount', 'onUnmounted', 'onReachBottom']) {
  vi.stubGlobal(name, (callback: (value?: unknown) => void) => {
    mocks.hooks[name] = callback
  })
}

const scope = { employeeId: 1, storeId: 2, accessToken: 'token' }
const savedOutfit = {
  id: 8,
  status: 'saved' as const,
  title: '通勤方案',
  summary: '通勤简约',
  description: '舒适通勤组合',
  conditions: null,
  plan_gender: 'male' as const,
  mannequin_image_ref: null as string | null,
  favorited: false,
  store_id: 2,
  service_id: null as number | null,
}
const detail = {
  outfit: savedOutfit,
  items: [
    { garment_id: 3, position: 1, item_snapshot: { id: 3, image_ref: 'private/3.png', category: 'tops', source: 'manual', gender: 'male', top_role: 'base' } },
    { garment_id: 4, position: 2, item_snapshot: { id: 4, image_ref: 'private/4.png', category: 'bottoms', source: 'manual', gender: 'male', top_role: null } },
  ],
}
const failedRender = { task_id: 12, outfit_id: 8, status: 'failed', error_code: 'render_failed', error_message: '生成失败' }
const succeededRender = { task_id: 12, outfit_id: 8, status: 'succeeded', error_code: null, error_message: null, image_ref: 'private/render.png' }
const options = {
  global: {
    stubs: {
      'scroll-view': { template: '<div><slot /></div>' },
      'GarmentImage': {
        name: 'GarmentImage',
        props: ['path', 'previewPaths'],
        template: '<div class="garment-image-stub" :data-path="path" />',
      },
      'MannequinImage': {
        name: 'MannequinImage',
        props: ['path'],
        template: '<div class="mannequin-image-stub" :data-path="path" />',
      },
      'wd-button': {
        props: ['type', 'disabled'],
        template: '<button :data-type="type" :disabled="disabled ? true : null" @click="$emit(\'click\', $event)"><slot /></button>',
      },
      'wd-loading': {
        props: ['text'],
        template: '<div data-test="loading">{{ text }}</div>',
      },
    },
  },
}

function openDetail() {
  const wrapper = mount(Detail, options)
  mocks.hooks.onLoad?.({ id: '8' })
  mocks.hooks.onShow?.()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.requireBusinessAccess.mockReturnValue(true)
  mocks.getOutfitSessionSnapshot.mockReturnValue(scope)
  mocks.readMannequinTaskRecovery.mockReturnValue(0)
  mocks.savedOutfits.mockResolvedValue({ data: [savedOutfit], lastPage: 1 })
  mocks.savedOutfit.mockResolvedValue(detail)
  mocks.mannequinRender.mockResolvedValue(failedRender)
  mocks.createMannequinRender.mockResolvedValue(13)
  mocks.getServiceDetail.mockResolvedValue({
    service: { id: 77, store_id: 2, created_by_employee_id: 1, customer_name: null, customer_phone: null, needs: null, status: 'open', created_at: null, updated_at: null },
    claim_links: [],
  })
  mocks.createServiceClaimLink.mockResolvedValue({ link_id: 21, token: 'token', expires_at: '2026-12-21T00:00:00Z', url: 'https://example.test/claim/21' })
  mocks.revokeServiceClaimLink.mockResolvedValue({ link_id: 21, revoked: true })
  Object.assign(uni, {
    setClipboardData: vi.fn(),
    showToast: vi.fn(),
    showModal: vi.fn(),
    previewImage: vi.fn(),
  })
})

describe('employee saved outfit pages', () => {
  it('shows summary, image group, mannequin status and both actions in the list', async () => {
    mocks.readMannequinTaskRecovery.mockReturnValue(12)
    mocks.mannequinRender.mockResolvedValue({ ...failedRender, status: 'processing', error_code: null, error_message: null })
    const wrapper = mount(List, options)
    mocks.hooks.onShow?.()
    await flushPromises()

    expect(mocks.savedOutfits).toHaveBeenCalledWith(1)
    expect(mocks.savedOutfit).toHaveBeenCalledWith(8)
    expect(wrapper.text()).toContain('通勤简约')
    expect(wrapper.text()).toContain('门店衣橱 · 2 件单品')
    expect(wrapper.text()).toContain('展示图生成中')
    const images = wrapper.findAllComponents({ name: 'GarmentImage' })
    expect(images).toHaveLength(2)
    expect(images[0].props('previewPaths')).toEqual(['private/3.png', 'private/4.png'])
    await wrapper.findAll('button').find(item => item.text() === '假人穿搭')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/outfit/detail?id=8' })
    await wrapper.findAll('button').find(item => item.text() === '一键试穿')!.trigger('click')
    expect(uni.navigateTo).toHaveBeenLastCalledWith({ url: '/pages/try-on/index?outfit_id=8' })
    wrapper.unmount()
  })

  it('hides the mannequin block when empty, generates with loading, and keeps retry with existing image', async () => {
    mocks.createMannequinRender.mockResolvedValue(13)
    mocks.mannequinRender.mockResolvedValue({ ...failedRender, task_id: 13, status: 'pending', error_code: null, error_message: null })
    const wrapper = openDetail()
    await flushPromises()

    expect(wrapper.text()).toContain('一键假人试穿')
    expect(wrapper.text()).not.toContain('假人展示图')
    expect(wrapper.text()).toContain('舒适通勤组合')
    expect(wrapper.findAll('button').find(item => item.text().includes('一键假人试穿'))!.attributes('class')).toContain('w-full')
    await wrapper.findAll('button').find(item => item.text().includes('一键假人试穿'))!.trigger('click')
    await flushPromises()
    expect(mocks.createMannequinRender).toHaveBeenCalledWith(8)
    expect(mocks.writeMannequinTaskRecovery).toHaveBeenCalledWith(scope, 8, 13)
    expect(wrapper.find('[data-test="loading"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('正在生成假人展示图…')
    wrapper.unmount()

    mocks.savedOutfit.mockResolvedValue({
      ...detail,
      outfit: { ...savedOutfit, mannequin_image_ref: 'private/render.png' },
    })
    mocks.mannequinRender.mockResolvedValue(succeededRender)
    mocks.createMannequinRender.mockResolvedValue(14)
    mocks.mannequinRender.mockResolvedValueOnce({ ...succeededRender, task_id: 14, status: 'processing', error_code: null, error_message: null })
    const second = openDetail()
    await flushPromises()
    expect(second.text()).toContain('假人展示图')
    const retry = second.findAll('button').find(item => item.text().includes('重试'))!
    expect(retry).toBeDefined()
    await retry.trigger('click')
    await flushPromises()
    expect(mocks.createMannequinRender).toHaveBeenCalledWith(8)
    expect(second.find('[data-test="loading"]').exists()).toBe(true)
    second.unmount()
  })

  it('prefers current outfit image and falls back to task result image after success', async () => {
    mocks.readMannequinTaskRecovery.mockReturnValue(12)
    mocks.mannequinRender.mockResolvedValue(succeededRender)
    mocks.savedOutfit
      .mockResolvedValueOnce(detail)
      .mockResolvedValueOnce({ ...detail, outfit: { ...savedOutfit, mannequin_image_ref: 'private/current.png' } })
    const current = openDetail()
    await flushPromises()
    expect(current.findComponent({ name: 'MannequinImage' }).props('path')).toBe('private/current.png')
    current.unmount()

    mocks.savedOutfit.mockReset().mockResolvedValue(detail)
    const fallback = openDetail()
    await flushPromises()
    expect(fallback.findComponent({ name: 'MannequinImage' }).props('path')).toBe('private/render.png')
    fallback.unmount()
  })

  it('keeps share claim links on the detail page and reports unavailable service', async () => {
    mocks.getServiceDetail.mockRejectedValueOnce({ statusCode: 501, message: '服务端暂未实现该接口' })
    mocks.savedOutfit.mockResolvedValueOnce({ ...detail, outfit: { ...savedOutfit, service_id: 77 } })
    const wrapper = openDetail()
    await flushPromises()
    expect(wrapper.text()).toContain('分享给顾客（可选）')
    expect(wrapper.text()).toContain('服务端暂未实现该接口')
    expect(wrapper.text()).not.toContain('创建并复制领取链接')
    wrapper.unmount()

    mocks.savedOutfit.mockResolvedValue({ ...detail, outfit: { ...savedOutfit, service_id: 77 } })
    mocks.getServiceDetail.mockResolvedValue({
      service: { id: 77, store_id: 2, created_by_employee_id: 1, customer_name: null, customer_phone: null, needs: null, status: 'open', created_at: null, updated_at: null },
      claim_links: [],
    })
    const shared = openDetail()
    await flushPromises()
    const create = shared.findAll('button').find(item => item.text().includes('创建并复制领取链接'))!
    expect(create).toBeDefined()
    await create.trigger('click')
    await flushPromises()
    expect(mocks.createServiceClaimLink).toHaveBeenCalledWith(77, expect.any(String))
    expect(uni.setClipboardData).toHaveBeenCalledWith(expect.objectContaining({ data: 'https://example.test/claim/21' }))
    expect(shared.text()).toContain('https://example.test/claim/21')
    shared.unmount()
  })
})
