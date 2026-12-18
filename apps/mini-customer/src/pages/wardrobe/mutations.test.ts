import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { computed, nextTick, onUnmounted, reactive, ref, watch } from 'vue'
import { garmentFixture, taxonomyFixture } from '@/test-fixtures'
import Add from './add.vue'
import Detail from './detail.vue'

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  create: vi.fn(),
  confirm: vi.fn(),
  start: vi.fn(),
  attach: vi.fn(),
  task: vi.fn(),
  update: vi.fn(),
  remove: vi.fn(),
  taxonomy: vi.fn(),
  token: { hasLogin: true, validToken: 'token' },
}))
vi.mock('@/api/wardrobe', () => ({ getWardrobeGarment: mocks.get, createWardrobeGarment: mocks.create, confirmRecognitionGarment: mocks.confirm, updateWardrobeGarment: mocks.update, deleteWardrobeGarment: mocks.remove }))
vi.mock('@/api/recognition', () => ({ createRecognitionTask: mocks.start, getRecognitionTask: mocks.task }))
vi.mock('@/api/taxonomy', () => ({ getGarmentTaxonomy: mocks.taxonomy }))
vi.mock('@/store/token', () => ({ useTokenStore: () => mocks.token }))
vi.mock('@/store/user', () => ({ useUserStore: () => ({ userInfo: { id: 1 } }) }))
const imageState = reactive({ status: 'empty', localPath: '', imagePath: '', progress: 0, error: '', recognitionTask: null as { task_id: number, status: 'pending' } | null })
const chooseImage = vi.fn(() => Object.assign(imageState, { status: 'choosing', localPath: '', imagePath: '', progress: 0, error: '', recognitionTask: null }))
vi.mock('@/hooks/useCustomerImage', () => ({
  useCustomerImage: () => ({
    state: imageState,
    choose: chooseImage,
    upload: vi.fn(),
    cancel: vi.fn(),
    reset: () => Object.assign(imageState, { status: 'empty', localPath: '', imagePath: '', error: '', progress: 0, recognitionTask: null }),
  }),
}))

let load: (query: { id?: string }) => void
let show: () => void
const item = garmentFixture({ image_ref: 'uploads/old.png', source: 'recognition' })
const attributes = {
  category: 'tops',
  category_id: 1,
  category_label: '上衣',
  subcategory: null,
  subcategory_id: null,
  subcategory_label: null,
  color: 'black',
  color_id: 2,
  color_label: '黑色',
  secondary_color: null,
  secondary_color_id: null,
  secondary_color_label: null,
  pattern: null,
  pattern_id: null,
  pattern_label: null,
  gender: null,
  top_role: null,
  season_ids: [3],
  seasons: ['spring'],
  season_labels: ['春季'],
  occasion_ids: [5],
  occasions: ['daily'],
  occasion_labels: ['日常'],
}
const confidence = { category: 0.9, subcategory: 0.9, color: 0.9, secondary_color: 0.9, pattern: 0.9, gender: 0.9, top_role: 0.9, seasons: 0.9, occasions: 0.9 }
// Match wd-cell's real API: interactive content is rendered by its default slot.
const options = { global: { stubs: { 'GarmentImage': true, 'wd-button': { props: ['disabled'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' }, 'wd-cell': { props: ['title', 'value'], template: '<div>{{ title }} {{ value }}<slot /></div>' } } } }
function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find(item => item.text().includes(text))!
}
async function setUploadedRecognition(taskId: number, imagePath = 'uploads/a.jpg', localPath = 'local.jpg') {
  imageState.status = 'choosing'
  await nextTick()
  imageState.status = 'ready'
  await nextTick()
  imageState.status = 'uploading'
  await nextTick()
  imageState.imagePath = imagePath
  imageState.localPath = localPath
  imageState.recognitionTask = { task_id: taskId, status: 'pending' }
  imageState.status = 'succeeded'
  await nextTick()
}
function pendingRecognitionTask(taskId: number) {
  return { task_id: taskId, status: 'pending' as const, result: null, error_code: null, error_message: null }
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('reactive', reactive)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('onUnmounted', onUnmounted)
  vi.stubGlobal('onLoad', (callback: typeof load) => {
    load = callback
  })
  vi.stubGlobal('onShow', (callback: typeof show) => {
    show = callback
  })
  vi.stubGlobal('onHide', vi.fn())
  Object.assign(imageState, { status: 'empty', localPath: '', imagePath: '', error: '', progress: 0, recognitionTask: null })
  mocks.token = reactive(mocks.token)
  mocks.token.hasLogin = true
  mocks.token.validToken = 'token'
  mocks.taxonomy.mockReset().mockResolvedValue(taxonomyFixture)
  mocks.get.mockReset().mockResolvedValue(item)
  mocks.create.mockReset().mockResolvedValue(undefined)
  mocks.confirm.mockReset().mockResolvedValue(undefined)
  mocks.start.mockReset().mockResolvedValue({ task_id: 7, status: 'pending' })
  mocks.task.mockReset().mockImplementation((taskId: number) => Promise.resolve({
    task_id: taskId,
    status: 'pending',
    result: null,
    error_code: null,
    error_message: null,
  }))
  vi.mocked(uni.getStorageSync).mockReturnValue(null)
  mocks.update.mockReset().mockResolvedValue(undefined)
  mocks.remove.mockReset().mockResolvedValue(undefined)
  vi.mocked(uni.navigateBack).mockClear()
  vi.mocked(uni.showModal).mockReset()
})
afterEach(() => vi.useRealTimers())

describe('wardrobe mutations', () => {
  it('renders every garment field with a title above full-width options', async () => {
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()

    const fields = wrapper.findAll('.garment-form-field')
    expect(fields.map(field => field.find('.garment-form-field-title').text())).toEqual([
      '分类 *',
      '二级分类',
      '主色',
      '辅色',
      '图案',
      '适用性别',
      '季节',
      '场合',
      '来源',
      '备注',
    ])
    expect(fields.every(field => field.find('.garment-form-field-content.w-full').exists())).toBe(true)
    expect(wrapper.findAll('.garment-form-field-content .justify-start').length).toBeGreaterThan(0)
    const genderField = fields.find(field => field.find('.garment-form-field-title').text() === '适用性别')!
    expect(genderField.text()).not.toContain('未设置')
    expect(genderField.text()).toContain('男装')
    expect(genderField.text()).toContain('女装')
    expect(genderField.text()).toContain('男女皆可')
    await button(wrapper, '上衣').trigger('click')
    await flushPromises()
    const topRoleField = wrapper.findAll('.garment-form-field').find(field => field.find('.garment-form-field-title').text() === '上身角色')!
    expect(topRoleField.text()).not.toContain('未设置')
    expect(topRoleField.text()).toContain('仅单穿')
    expect(topRoleField.text()).toContain('可作内搭')
    expect(topRoleField.text()).toContain('可作外套')
    expect(topRoleField.text()).toContain('内搭/外套皆可')
    wrapper.unmount()
  })

  it('clears an invalid subcategory when the category changes', async () => {
    mocks.task.mockResolvedValue({ task_id: 7, status: 'succeeded', result: { attributes, confidence, needs_review: false }, error_code: null, error_message: null })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()

    await button(wrapper, '上衣').trigger('click')
    await button(wrapper, 'T恤').trigger('click')
    await button(wrapper, '下装').trigger('click')
    expect(wrapper.text()).not.toContain('T恤')

    await setUploadedRecognition(7)
    await wrapper.vm.$nextTick()
    await flushPromises()
    await button(wrapper, '下装').trigger('click')
    await button(wrapper, '确认并入橱').trigger('click')
    await flushPromises()
    expect(mocks.confirm).toHaveBeenCalledWith(expect.objectContaining({ category_id: 2, subcategory_id: null }), 7)
    wrapper.unmount()
  })

  it('lets the user edit recognition candidates before a single explicit confirmation', async () => {
    let finish!: () => void
    mocks.confirm.mockReturnValueOnce(new Promise<void>(resolve => finish = resolve))
    mocks.task.mockResolvedValue({
      task_id: 7,
      status: 'succeeded',
      result: { attributes, confidence, needs_review: true },
      error_code: null,
      error_message: null,
    })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await setUploadedRecognition(7)
    await wrapper.vm.$nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('待确认')
    expect(wrapper.text()).not.toContain('上传 / 重试')
    expect(wrapper.text()).not.toContain('取消上传')
    expect(wrapper.text()).not.toContain('取消选择')
    expect(wrapper.text()).toContain('候选置信度')
    expect(wrapper.text()).toContain('分类 90%')
    expect(mocks.confirm).not.toHaveBeenCalled()
    await button(wrapper, '蓝色').trigger('click')
    await button(wrapper, '确认并入橱').trigger('click')
    await button(wrapper, '保存中').trigger('click')
    expect(mocks.confirm).toHaveBeenCalledOnce()
    expect(mocks.confirm).toHaveBeenCalledWith(expect.objectContaining({ category_id: 1, color_id: 4, image_ref: 'uploads/a.jpg', season_ids: [3], occasion_ids: [5] }), 7)
    finish()
    await flushPromises()
    expect(uni.navigateBack).toHaveBeenCalledOnce()
    wrapper.unmount()
  })

  it('allows replacing or removing the photo after recognition succeeds', async () => {
    mocks.task.mockResolvedValueOnce({
      task_id: 7,
      status: 'succeeded',
      result: { attributes, confidence, needs_review: true },
      error_code: null,
      error_message: null,
    }).mockResolvedValueOnce({
      task_id: 8,
      status: 'succeeded',
      result: { attributes, confidence, needs_review: true },
      error_code: null,
      error_message: null,
    })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await setUploadedRecognition(7)
    await wrapper.vm.$nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('待确认')

    await button(wrapper, '选择照片').trigger('click')
    expect(chooseImage).toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('待确认')

    await wrapper.vm.$nextTick()
    await setUploadedRecognition(8, 'uploads/b.jpg', 'local-b.jpg')
    await flushPromises()
    await button(wrapper, '移除照片').trigger('click')
    await wrapper.vm.$nextTick()
    expect(imageState.status).toBe('empty')
    expect(wrapper.text()).not.toContain('待确认')
    wrapper.unmount()
  })

  it('retries recognition after failure', async () => {
    mocks.start.mockReset().mockResolvedValue({ task_id: 8, status: 'pending' })
    mocks.task.mockReset()
      .mockResolvedValueOnce({ task_id: 7, status: 'failed', result: null, error_code: 'failed', error_message: '识别失败' })
      .mockResolvedValueOnce({
        task_id: 8,
        status: 'succeeded',
        result: { attributes, confidence, needs_review: true },
        error_code: null,
        error_message: null,
      })
      .mockImplementation((taskId: number) => Promise.resolve(pendingRecognitionTask(taskId)))
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await setUploadedRecognition(7)
    await wrapper.vm.$nextTick()
    await flushPromises()
    await button(wrapper, '重试识别').trigger('click')
    await flushPromises()
    expect(mocks.start).toHaveBeenCalledOnce()
    expect(wrapper.text()).toContain('待确认')
    wrapper.unmount()
  })

  it('stops the loading indicator after a query error and resumes the current task', async () => {
    vi.useFakeTimers()
    let resumed = false
    mocks.task.mockImplementation(() => {
      if (resumed)
        return Promise.resolve({ task_id: 7, status: 'succeeded', result: { attributes, confidence, needs_review: false }, error_code: null, error_message: null })
      if (mocks.task.mock.calls.length === 2)
        return Promise.reject(new Error('网络中断'))
      return Promise.resolve(pendingRecognitionTask(7))
    })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await setUploadedRecognition(7)
    await flushPromises()
    expect(wrapper.text()).toContain('排队中')
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(wrapper.text()).toContain('自动查询已暂停')
    expect(wrapper.find('.loading-spinner').exists()).toBe(false)
    expect(wrapper.text()).toContain('继续查询')
    expect(button(wrapper, '保存衣物').attributes('disabled')).toBeDefined()

    resumed = true
    await button(wrapper, '继续查询').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('已完成，待确认')
    expect(mocks.start).not.toHaveBeenCalled()
    expect(mocks.task).toHaveBeenCalledTimes(4)
    wrapper.unmount()
  })

  it('keeps the uploaded image and allows manual entry after recognition fails', async () => {
    mocks.task.mockResolvedValue({
      task_id: 7,
      status: 'failed',
      result: null,
      error_code: 'failed',
      error_message: '识别失败',
    })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await setUploadedRecognition(7)
    await flushPromises()
    await button(wrapper, '转手动录入').trigger('click')
    await button(wrapper, '上衣').trigger('click')
    await button(wrapper, '保存衣物').trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith(expect.objectContaining({ image_ref: 'uploads/a.jpg', category_id: 1 }))
    expect(mocks.confirm).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('requires an uploaded image and waits for automatic recognition', async () => {
    mocks.task.mockResolvedValue({ task_id: 7, status: 'pending', result: null, error_code: null, error_message: null })
    const wrapper = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await button(wrapper, '保存衣物').trigger('click')
    expect(wrapper.text()).toContain('请选择分类')
    await button(wrapper, '上衣').trigger('click')
    await button(wrapper, '保存衣物').trigger('click')
    expect(wrapper.text()).toContain('请先选择并上传衣物照片')
    expect(mocks.create).not.toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('移除照片')
    Object.assign(imageState, { status: 'uploading', imagePath: '', localPath: 'local.jpg' })
    await wrapper.vm.$nextTick()
    expect(button(wrapper, '保存衣物').attributes('disabled')).toBeDefined()
    await setUploadedRecognition(7)
    await flushPromises()
    expect(mocks.start).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('排队中')
    expect(wrapper.find('.loading-spinner').exists()).toBe(true)
    expect(button(wrapper, '保存衣物').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('移除照片')
    expect(mocks.create).not.toHaveBeenCalled()
    wrapper.unmount()

    mocks.create.mockRejectedValueOnce({ message: '分类无效' })
    const failed = mount(Add, options)
    load({})
    show()
    await flushPromises()
    await button(failed, '上衣').trigger('click')
    await button(failed, '保存衣物').trigger('click')
    await flushPromises()
    expect(failed.text()).toContain('分类无效')
    failed.unmount()
  })

  it('preserves source and sends only a successfully uploaded image when editing', async () => {
    const wrapper = mount(Add, options)
    load({ id: '8' })
    await flushPromises()
    Object.assign(imageState, { status: 'ready', localPath: 'local.png' })
    await button(wrapper, '保存衣物').trigger('click')
    expect(mocks.update).not.toHaveBeenCalled()
    Object.assign(imageState, { status: 'succeeded', imagePath: 'uploads/new.png' })
    await wrapper.vm.$nextTick()
    await button(wrapper, '保存衣物').trigger('click')
    await flushPromises()
    expect(mocks.update).toHaveBeenCalledWith(8, { image_ref: 'uploads/new.png' })
    wrapper.unmount()
  })

  it('can remove an existing image and does not send an unfinished selection', async () => {
    const wrapper = mount(Add, options)
    load({ id: '8' })
    await flushPromises()
    Object.assign(imageState, { status: 'failed', localPath: 'local.png', error: '上传失败' })
    await button(wrapper, '保存衣物').trigger('click')
    expect(mocks.update).not.toHaveBeenCalled()
    await button(wrapper, '移除照片').trigger('click')
    await button(wrapper, '保存衣物').trigger('click')
    await flushPromises()
    expect(mocks.update).toHaveBeenCalledWith(8, { image_ref: null })
    wrapper.unmount()
  })

  it('discards an in-flight edit load after the account changes', async () => {
    let finish!: (value: typeof item) => void
    mocks.get.mockReturnValueOnce(new Promise((resolve) => {
      finish = resolve
    }))
    const wrapper = mount(Add, options)
    load({ id: '8' })
    mocks.token.validToken = 'other'
    finish(item)
    await flushPromises()
    expect(wrapper.text()).toContain('登录状态已变更')
    expect(wrapper.find('textarea').exists()).toBe(false)
    wrapper.unmount()
  })

  it('deletes only after confirmation and blocks duplicate calls', async () => {
    let resolve!: () => void
    mocks.remove.mockReturnValueOnce(new Promise<void>((done) => {
      resolve = done
    }))
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    await button(wrapper, '删除').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]!
    modal.success?.({ confirm: false, cancel: true })
    modal.complete?.({} as UniApp.GeneralCallbackResult)
    expect(mocks.remove).not.toHaveBeenCalled()
    await wrapper.vm.$nextTick()
    await button(wrapper, '删除').trigger('click')
    const confirmed = vi.mocked(uni.showModal).mock.calls[1][0]!
    confirmed.success?.({ confirm: true, cancel: false })
    confirmed.complete?.({} as UniApp.GeneralCallbackResult)
    await wrapper.vm.$nextTick()
    await button(wrapper, '删除中').trigger('click')
    expect(mocks.remove).toHaveBeenCalledOnce()
    resolve()
    await flushPromises()
    expect(uni.navigateBack).toHaveBeenCalledOnce()
    wrapper.unmount()
  })

  it('keeps detail available and reports deletion failures', async () => {
    mocks.remove.mockRejectedValueOnce({ message: '删除失败，请重试' })
    const wrapper = mount(Detail, options)
    load({ id: '8' })
    show()
    await flushPromises()
    await button(wrapper, '删除').trigger('click')
    const modal = vi.mocked(uni.showModal).mock.calls[0][0]!
    modal.success?.({ confirm: true, cancel: false })
    modal.complete?.({} as UniApp.GeneralCallbackResult)
    await flushPromises()
    expect(uni.showToast).toHaveBeenCalledWith({ title: '删除失败，请重试', icon: 'none' })
    expect(uni.navigateBack).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('编辑')
    wrapper.unmount()
  })
})
