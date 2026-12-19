import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref, watch } from 'vue'
import Component from './GarmentImage.vue'

const mocks = vi.hoisted(() => ({
  fetchPrivateImage: vi.fn(),
}))

vi.mock('@/api/images', () => ({ fetchPrivateImage: mocks.fetchPrivateImage }))

vi.stubGlobal('ref', ref)
vi.stubGlobal('watch', watch)

beforeEach(() => {
  mocks.fetchPrivateImage.mockReset().mockResolvedValue('blob:private-image')
  uni.previewImage = vi.fn()
})

describe('garmentImage', () => {
  it('列表场景禁用预览，点击图片不调用预览', async () => {
    const wrapper = mount(Component, { props: { path: 'private/1.png', previewDisabled: true } })
    await flushPromises()

    expect(mocks.fetchPrivateImage).toHaveBeenCalledWith('private/1.png')
    await wrapper.find('image').trigger('click')
    expect(uni.previewImage).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('未禁用预览时点击图片预览当前图片', async () => {
    const wrapper = mount(Component, { props: { path: 'private/1.png' } })
    await flushPromises()

    await wrapper.find('image').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({ urls: ['blob:private-image'] })
    wrapper.unmount()
  })

  it('点击图片组时按当前方案顺序预览完整图片组', async () => {
    mocks.fetchPrivateImage.mockImplementation(async (path: string) => `blob:${path}`)
    const wrapper = mount(Component, {
      props: {
        path: 'private/2.png',
        previewPaths: ['private/1.png', 'private/2.png', 'private/3.png'],
      },
    })
    await flushPromises()

    await wrapper.find('image').trigger('click')
    await flushPromises()
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: ['blob:private/1.png', 'blob:private/2.png', 'blob:private/3.png'],
      current: 'blob:private/2.png',
    })
    wrapper.unmount()
  })
})
