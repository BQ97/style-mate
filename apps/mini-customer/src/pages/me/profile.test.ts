import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, expect, it, vi } from 'vitest'
import { computed, reactive, ref, watch } from 'vue'
import Profile from './profile.vue'

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  updatePhone: vi.fn(),
  uploadSubject: vi.fn(),
  getSubject: vi.fn(),
  getDefault: vi.fn(),
  dialog: { prompt: vi.fn(), confirm: vi.fn() },
  token: { validToken: '', ensureValidSession: (): boolean => false },
  user: { userInfo: null as null | Record<string, unknown>, fetchUserInfo: vi.fn(), getProfileRevision: (): number => 0, setUserInfoIfCurrent: vi.fn() },
  chooseMedia: vi.fn(),
  chooseImage: vi.fn(),
  showActionSheet: vi.fn(),
}))

vi.mock('@wot-ui/ui/composables', () => ({ useDialog: () => mocks.dialog }))
vi.mock('@/api/customer', () => ({
  updateCustomerProfile: mocks.update,
  updateCustomerPhone: mocks.updatePhone,
}))
vi.mock('@/api/try-on', () => ({
  uploadCustomerSubject: mocks.uploadSubject,
  getCustomerSubject: mocks.getSubject,
  getDefaultCustomerSubject: mocks.getDefault,
}))
vi.mock('@/store', () => ({ useTokenStore: () => mocks.token, useUserStore: () => mocks.user }))

let show: () => void
let hide: () => void
const options = { global: { stubs: {
  'wd-cell': { props: ['title', 'value'], template: '<button @click="$emit(\'click\')">{{ title }} {{ value }}<slot /></button>' },
  'wd-button': true,
  'wd-dialog': true,
} } }

beforeEach(() => {
  vi.useRealTimers()
  vi.clearAllMocks()
  mocks.token = reactive({ validToken: 'token', ensureValidSession: () => true })
  mocks.user = reactive({
    userInfo: { id: 1, name: '姓名', nickname: '昵称', mobile: '13800000000', gender: null },
    fetchUserInfo: vi.fn().mockResolvedValue({ id: 1, name: '姓名', nickname: '昵称', mobile: '13800000000', gender: null }),
    getProfileRevision: () => 3,
    setUserInfoIfCurrent: vi.fn().mockReturnValue(true),
  })
  mocks.dialog.prompt.mockResolvedValue({ action: 'cancel' })
  mocks.dialog.confirm.mockResolvedValue({ action: 'cancel' })
  mocks.getDefault.mockResolvedValue({ subject_id: 12, status: 'succeeded', image_url: 'subjects/current.jpg' })
  vi.stubGlobal('ref', ref)
  vi.stubGlobal('computed', computed)
  vi.stubGlobal('watch', watch)
  vi.stubGlobal('definePage', vi.fn())
  vi.stubGlobal('onShow', (fn: typeof show) => {
    show = fn
  })
  vi.stubGlobal('onHide', (fn: typeof hide) => {
    hide = fn
  })
  vi.stubGlobal('onUnload', vi.fn())
  vi.stubEnv('VITE_CUSTOMER_PUBLIC_IMAGE_BASE', 'https://example.test/storage')
  vi.stubGlobal('uni', {
    showToast: vi.fn(),
    showActionSheet: mocks.showActionSheet,
    chooseMedia: mocks.chooseMedia,
    chooseImage: mocks.chooseImage,
  })
})

it('renders read-only rows and independently edits nickname', async () => {
  mocks.dialog.prompt.mockResolvedValue({ action: 'confirm', value: '新昵称' })
  mocks.update.mockResolvedValue({ customer: { id: 1, name: '姓名', nickname: '新昵称', gender: null } })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  expect(wrapper.text()).toContain('昵称')
  expect(wrapper.text()).toContain('姓名')
  expect(wrapper.text()).toContain('138****0000')
  expect(wrapper.text()).toContain('个人照片')

  await wrapper.findAll('button').find(button => button.text().includes('昵称'))!.trigger('click')
  await flushPromises()
  expect(mocks.dialog.prompt).toHaveBeenCalledWith(expect.objectContaining({ title: '修改昵称' }))
  expect(mocks.update).toHaveBeenCalledWith({ nickname: '新昵称' })
})

it('does not submit when the field dialog is cancelled', async () => {
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('姓名'))!.trigger('click')
  await flushPromises()
  expect(mocks.update).not.toHaveBeenCalled()
})

it('shows server errors without replacing the old field value', async () => {
  mocks.dialog.prompt.mockResolvedValue({ action: 'confirm', value: '新昵称' })
  mocks.update.mockRejectedValue(new Error('号码冲突'))
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('昵称'))!.trigger('click')
  await flushPromises()
  expect(wrapper.text()).toContain('号码冲突')
  expect(wrapper.text()).toContain('昵称 昵称')
  expect(mocks.user.userInfo.nickname).toBe('昵称')
})

it('uses an action sheet for gender and ignores cancel', async () => {
  mocks.update.mockResolvedValue({ customer: { id: 1, name: '姓名', nickname: '昵称', gender: 'female' } })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('性别'))!.trigger('click')
  const actionSheet = mocks.showActionSheet.mock.calls[0][0]
  expect(actionSheet.title).toBe('请选择性别')
  actionSheet.success({ tapIndex: 2 })
  await flushPromises()
  expect(mocks.update).not.toHaveBeenCalled()
  actionSheet.success({ tapIndex: 1 })
  await flushPromises()
  expect(mocks.update).toHaveBeenCalledWith({ gender: 'female' })
})

it('uses the Wot Dialog phone capability and submits the authorization code', async () => {
  mocks.updatePhone.mockResolvedValue({ customer: { id: 1, mobile: '139****0000' }, changes_remaining: 2 })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('手机号'))!.trigger('click')
  const dialogOptions = mocks.dialog.confirm.mock.calls[0][0]
  expect(dialogOptions.confirmButtonProps.openType).toBe('getPhoneNumber')
  await dialogOptions.confirmButtonProps.onGetphonenumber({ detail: { code: 'phone-code' } })
  await flushPromises()
  expect(mocks.updatePhone).toHaveBeenCalledWith('phone-code')
})

it('keeps phone authorization rejection visible without submitting', async () => {
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('手机号'))!.trigger('click')
  const dialogOptions = mocks.dialog.confirm.mock.calls[0][0]
  await dialogOptions.confirmButtonProps.onGetphonenumber({ detail: { errMsg: 'getPhoneNumber:fail user deny' } })
  await flushPromises()
  expect(mocks.updatePhone).not.toHaveBeenCalled()
  expect(wrapper.text()).toContain('需要授权微信手机号才能变更')
})

it('uploads a personal photo and sets the analyzed subject as default', async () => {
  mocks.chooseImage.mockImplementation(options => options.success({
    tempFilePaths: ['/tmp/person.jpg'],
    tempFiles: [{ size: 100 }],
  }))
  mocks.uploadSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'succeeded',
    appearance_gender: 'female',
    error_code: null,
    error_message: null,
  })
  mocks.getDefault
    .mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/current.jpg' })
    .mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('个人照片'))!.trigger('click')
  await flushPromises()
  expect(mocks.uploadSubject).toHaveBeenCalledWith('/tmp/person.jpg', true)
  expect(mocks.getDefault).toHaveBeenCalledTimes(2)
  expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/subjects/new.jpg')
  expect(wrapper.text()).toContain('重新上传')
})

it('polls a processing personal photo and renders the completed default', async () => {
  vi.useFakeTimers()
  mocks.chooseImage.mockImplementation(options => options.success({
    tempFilePaths: ['/tmp/person.jpg'],
    tempFiles: [{ size: 100 }],
  }))
  mocks.uploadSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'processing',
    appearance_gender: null,
    error_code: null,
    error_message: null,
  })
  mocks.getSubject
    .mockResolvedValueOnce({
      subject_id: 13,
      subject_analysis_task_id: 15,
      image_url: 'subjects/new.jpg',
      status: 'processing',
      appearance_gender: null,
      error_code: null,
      error_message: null,
    })
    .mockResolvedValueOnce({
      subject_id: 13,
      subject_analysis_task_id: 15,
      image_url: 'subjects/new.jpg',
      status: 'succeeded',
      appearance_gender: 'female',
      error_code: null,
      error_message: null,
    })
  mocks.getDefault
    .mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/current.jpg' })
    .mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('个人照片'))!.trigger('click')
  await flushPromises()
  expect(mocks.uploadSubject).toHaveBeenCalledWith('/tmp/person.jpg', true)
  expect(mocks.getSubject).not.toHaveBeenCalled()

  await vi.advanceTimersByTimeAsync(2000)
  expect(mocks.getSubject).toHaveBeenCalledTimes(1)
  await vi.advanceTimersByTimeAsync(2000)
  await flushPromises()

  expect(mocks.getSubject).toHaveBeenCalledTimes(2)
  expect(mocks.getDefault).toHaveBeenCalledTimes(2)
  expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/subjects/new.jpg')
  vi.useRealTimers()
})

it('stops polling after the personal photo analysis timeout', async () => {
  vi.useFakeTimers()
  mocks.chooseImage.mockImplementation(options => options.success({
    tempFilePaths: ['/tmp/person.jpg'],
    tempFiles: [{ size: 100 }],
  }))
  mocks.uploadSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'processing',
    appearance_gender: null,
    error_code: null,
    error_message: null,
  })
  mocks.getSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'processing',
    appearance_gender: null,
    error_code: null,
    error_message: null,
  })

  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('个人照片'))!.trigger('click')
  await flushPromises()
  await vi.advanceTimersByTimeAsync(120000)
  await flushPromises()

  expect(mocks.getSubject).toHaveBeenCalledTimes(60)
  expect(vi.getTimerCount()).toBe(0)
  expect(wrapper.text()).toContain('本人照片分析超时，请稍后重试')
  vi.useRealTimers()
})

it('keeps the photo request active when the native chooser hides the page', async () => {
  vi.useFakeTimers()
  let chooseOptions: { success: (result: { tempFilePaths: string[], tempFiles: { size: number }[] }) => void } | undefined
  mocks.chooseImage.mockImplementation((options) => {
    chooseOptions = options
  })
  mocks.uploadSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'processing',
    appearance_gender: null,
    error_code: null,
    error_message: null,
  })
  mocks.getSubject.mockResolvedValue({
    subject_id: 13,
    subject_analysis_task_id: 15,
    image_url: 'subjects/new.jpg',
    status: 'succeeded',
    appearance_gender: 'female',
    error_code: null,
    error_message: null,
  })
  mocks.getDefault
    .mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/current.jpg' })
    .mockResolvedValueOnce({ subject_id: 12, status: 'succeeded', image_url: 'subjects/current.jpg' })
    .mockResolvedValueOnce({ subject_id: 13, status: 'succeeded', image_url: 'subjects/new.jpg' })
  mocks.user.getProfileRevision = vi.fn()
    .mockReturnValueOnce(3)
    .mockReturnValueOnce(3)
    .mockReturnValue(4)
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  await wrapper.findAll('button').find(button => button.text().includes('个人照片'))!.trigger('click')
  hide()
  show()
  await flushPromises()
  chooseOptions?.success({
    tempFilePaths: ['/tmp/person.jpg'],
    tempFiles: [{ size: 100 }],
  })
  await flushPromises()
  expect(mocks.uploadSubject).toHaveBeenCalledWith('/tmp/person.jpg', true)
  await vi.advanceTimersByTimeAsync(2000)
  await flushPromises()
  expect(mocks.getSubject).toHaveBeenCalledWith(13)
  expect(mocks.getDefault).toHaveBeenCalledTimes(3)
  expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/subjects/new.jpg')
  vi.useRealTimers()
})

it('shows the existing personal photo and allows re-uploading it', async () => {
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  expect(wrapper.find('image').attributes('src')).toBe('https://example.test/storage/subjects/current.jpg')
  expect(wrapper.text()).toContain('重新上传')
  await wrapper.findAll('button').find(button => button.text().includes('个人照片'))!.trigger('click')
  expect(mocks.chooseImage).toHaveBeenCalledWith(expect.objectContaining({ sizeType: ['compressed'] }))
})

it('offers upload when there is no personal photo', async () => {
  mocks.getDefault.mockResolvedValue({ subject_id: null, status: 'none', image_url: null })
  const wrapper = mount(Profile, options)
  show()
  await flushPromises()
  expect(wrapper.find('image').exists()).toBe(false)
  expect(wrapper.text()).toContain('上传本人照片')
})
