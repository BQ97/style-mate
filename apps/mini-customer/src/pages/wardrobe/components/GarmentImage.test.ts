import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { computed, nextTick, ref, watch } from 'vue'
import GarmentImage from './GarmentImage.vue'

beforeEach(() => {
  vi.clearAllMocks()
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('uni', { previewImage: vi.fn() })
})
afterEach(() => {
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
})

describe('wardrobe image display', () => {
  it('distinguishes no image, missing config, invalid config and invalid image path', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', '')
    const wrapper = mount(GarmentImage, { props: { path: null } })
    expect(wrapper.text()).toContain('暂无图片')
    await wrapper.setProps({ path: 'garments/a.png' })
    expect(wrapper.text()).toContain('图片服务未配置')
    wrapper.unmount()

    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'ftp://example.com/storage')
    const invalid = mount(GarmentImage, { props: { path: 'garments/a.png' } })
    expect(invalid.text()).toContain('图片服务配置无效')
    expect(invalid.find('image').exists()).toBe(false)
    invalid.unmount()

    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.com/storage')
    const badPath = mount(GarmentImage, { props: { path: '../a.png' } })
    expect(badPath.text()).toContain('图片地址无效')
    expect(badPath.find('image').exists()).toBe(false)
    badPath.unmount()
  })

  it('shows loading failure only after an image error and retries for a different path', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.com/storage')
    const wrapper = mount(GarmentImage, { props: { path: 'garments/a.png' } })
    expect(wrapper.find('image').attributes('src')).toBe('https://example.com/storage/garments/a.png')
    await wrapper.find('image').trigger('error')
    expect(wrapper.text()).toContain('图片加载失败')
    await wrapper.setProps({ path: 'garments/b.png' })
    expect(wrapper.find('image').attributes('src')).toBe('https://example.com/storage/garments/b.png')
    wrapper.unmount()
  })

  it('previews a valid server image and does not preview a missing image', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.com/storage')
    const wrapper = mount(GarmentImage, { props: { path: 'garments/a.png' } })
    await wrapper.find('view').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: ['https://example.com/storage/garments/a.png'],
      current: 'https://example.com/storage/garments/a.png',
    })
    wrapper.unmount()

    const missing = mount(GarmentImage, { props: { path: null } })
    await missing.find('view').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledOnce()
    missing.unmount()
  })

  it('previews all valid images in the group starting from the clicked image', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.com/storage')
    const wrapper = mount(GarmentImage, {
      props: {
        path: 'garments/b.png',
        previewPaths: ['garments/a.png', null, '../invalid.png', 'garments/b.png', 'garments/c.png', 'garments/a.png'],
      },
    })
    await wrapper.find('view').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: [
        'https://example.com/storage/garments/a.png',
        'https://example.com/storage/garments/b.png',
        'https://example.com/storage/garments/c.png',
      ],
      current: 'https://example.com/storage/garments/b.png',
    })
    wrapper.unmount()
  })

  it('previews a local image and adapts its area to the original ratio', async () => {
    const wrapper = mount(GarmentImage, {
      props: { path: null, localPath: 'file:///local/a.png', adaptive: true },
    })
    const image = wrapper.find('image')
    expect(image.attributes('mode')).toBe('aspectFit')
    image.element.dispatchEvent(new CustomEvent('load', {
      detail: { width: 800, height: 1200 },
    }))
    await nextTick()
    expect(wrapper.find('view').attributes('style')).toContain('aspect-ratio: 0.6666666666666666')
    await wrapper.find('view').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: ['file:///local/a.png'],
      current: 'file:///local/a.png',
    })
    wrapper.unmount()
  })

  it('does not preview when preview is disabled', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.com/storage')
    const wrapper = mount(GarmentImage, {
      props: { path: 'garments/a.png', previewDisabled: true },
    })
    await wrapper.find('view').trigger('click')
    expect(uni.previewImage).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('limits a quarter-screen image to 25vh while keeping the original aspect', () => {
    const wrapper = mount(GarmentImage, {
      props: { path: null, localPath: 'file:///local/a.png', quarterScreen: true },
    })
    expect(wrapper.find('view').attributes('style')).toContain('height: 25vh')
    expect(wrapper.find('image').attributes('mode')).toBe('aspectFit')
    wrapper.unmount()
  })
})
