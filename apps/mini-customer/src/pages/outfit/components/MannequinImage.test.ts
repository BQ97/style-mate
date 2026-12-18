import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, ref, watch } from 'vue'
import MannequinImage from './MannequinImage.vue'

const options = { global: { stubs: { 'wd-button': { template: '<button @click="$emit(\'click\')"><slot /></button>' } } } }
beforeEach(() => {
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('uni', { previewImage: vi.fn() })
})
afterEach(() => {
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
})
describe('mannequin image display', () => {
  it('distinguishes missing and invalid configuration from an invalid image path', () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', '')
    const missing = mount(MannequinImage, { ...options, props: { path: 'renders/a.png' } })
    expect(missing.text()).toContain('图片服务未配置')
    expect(missing.find('image').exists()).toBe(false)
    missing.unmount()
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'ftp://example.test/storage')
    const invalid = mount(MannequinImage, { ...options, props: { path: 'renders/a.png' } })
    expect(invalid.text()).toContain('图片服务配置无效')
    expect(invalid.find('image').exists()).toBe(false)
    invalid.unmount()
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
    const invalidPath = mount(MannequinImage, { ...options, props: { path: '../a.png' } })
    expect(invalidPath.text()).toContain('图片地址无效')
    expect(invalidPath.find('image').exists()).toBe(false)
    invalidPath.unmount()
  })
  it('retries the same image after a loading error and resets when its path changes', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
    const wrapper = mount(MannequinImage, { ...options, props: { path: 'renders/a.png' } })
    expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/renders/a.png')
    await wrapper.find('image').trigger('error')
    expect(wrapper.text()).toContain('假人图加载失败')
    await wrapper.find('button').trigger('click')
    expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/renders/a.png')
    await wrapper.find('image').trigger('error')
    await wrapper.setProps({ path: 'renders/b.png' })
    expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/renders/b.png')
    wrapper.unmount()
  })
  it('previews the valid mannequin image when clicked', async () => {
    vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
    const wrapper = mount(MannequinImage, { ...options, props: { path: 'renders/a.png' } })
    await wrapper.find('image').trigger('click')
    expect(uni.previewImage).toHaveBeenCalledWith({
      urls: ['https://example.test/storage/renders/a.png'],
      current: 'https://example.test/storage/renders/a.png',
    })
    wrapper.unmount()
  })
})
