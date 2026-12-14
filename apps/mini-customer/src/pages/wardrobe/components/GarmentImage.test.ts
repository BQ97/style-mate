import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { computed, ref, watch } from 'vue'
import GarmentImage from './GarmentImage.vue'

beforeEach(() => {
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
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

    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'http://example.com/storage')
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
})
