import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

vi.stubGlobal('definePage', () => {})

describe('employee help and privacy notice', () => {
  it('explains the four feature flow and keeps try-on optional', () => {
    const wrapper = mount(Page)

    expect(wrapper.text()).toContain('衣物识别')
    expect(wrapper.text()).toContain('识别失败可以重试或手动录入')
    expect(wrapper.text()).toContain('假人展示图另行生成')
    expect(wrapper.text()).toContain('试穿是独立的可选步骤')
    expect(wrapper.text()).toContain('未提供本人照片，也能管理衣物、生成文字方案和查看假人展示图')
    expect(wrapper.text()).not.toContain('顾客领取')
    expect(wrapper.text()).not.toContain('门店订阅')
    wrapper.unmount()
  })

  it('states image-link accessibility and task deletion limits without inventing retention periods', () => {
    const wrapper = mount(Page)

    expect(wrapper.text()).toContain('持有直链者无需登录即可访问')
    expect(wrapper.text()).toContain('删除试穿任务不会自动删除上传原图')
    expect(wrapper.text()).not.toMatch(/保留\s*\d+\s*(天|日)/)
    wrapper.unmount()
  })
})
