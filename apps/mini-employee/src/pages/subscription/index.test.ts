import { flushPromises, mount } from '@vue/test-utils'
import { computed, ref, watch } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Page from './index.vue'

const mocks = vi.hoisted(() => ({
  hooks: {} as Record<string, () => void>,
  role: null as { value: 'employee' | 'store_manager' } | null,
  token: null as { value: string } | null,
  current: vi.fn(),
  plans: vi.fn(),
  orders: vi.fn(),
  order: vi.fn(),
  create: vi.fn(),
  pay: vi.fn(),
  access: vi.fn(),
}))
vi.mock('@/store', () => ({
  useBranchStore: () => ({ currentBranch: { id: '7', name: '测试门店', role: mocks.role?.value } }),
  useTokenStore: () => ({ get validToken() { return mocks.token?.value || '' } }),
}))
vi.mock('@/api/subscription', () => ({
  getSubscriptionCurrent: mocks.current,
  listSubscriptionPlans: mocks.plans,
  listSubscriptionOrders: mocks.orders,
  getSubscriptionOrder: mocks.order,
  createSubscriptionOrder: mocks.create,
  simulateSubscriptionPayment: mocks.pay,
}))
vi.mock('@/router/access', () => ({ requireBusinessAccess: mocks.access }))

vi.stubGlobal('ref', ref)
vi.stubGlobal('computed', computed)
vi.stubGlobal('watch', watch)
vi.stubGlobal('definePage', () => {})
for (const name of ['onShow', 'onHide', 'onUnload']) {
  vi.stubGlobal(name, (callback: () => void) => {
    mocks.hooks[name] = callback
  })
}

const plan = {
  id: 3,
  code: 'annual',
  name: '年度套餐',
  description: '门店服务权益',
  duration_label: '一年',
  duration_days: 365,
  benefits: ['搭配生成', '假人图', '试穿'],
  display_price: '999.00',
  currency: 'CNY',
}
const planSnapshot = {
  plan_id: 3,
  code: 'annual',
  name: '年度套餐',
  duration_label: '一年',
  duration_days: 365,
  benefits: ['搭配生成', '假人图', '试穿'],
  display_price: '999.00',
  currency: 'CNY',
}
const current = {
  status: 'none',
  active: false,
  plan: null,
  started_at: null,
  expires_at: null,
  pending_order: null,
}
const order = {
  id: 22,
  status: 'pending',
  amount: '999.00',
  currency: 'CNY',
  plan: planSnapshot,
  paid_at: null,
  created_at: '2026-12-13T04:00:00.000000Z',
  is_simulated: true,
}
const orderPage = { current_page: 1, last_page: 1, data: [] }

function openPage() {
  const wrapper = mount(Page, {
    global: {
      stubs: {
        'wd-button': {
          props: ['disabled', 'loading'],
          template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
        },
      },
    },
  })
  mocks.hooks.onShow()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.hooks = {}
  mocks.role = ref('store_manager')
  mocks.token = ref('test-token')
  mocks.access.mockReturnValue(true)
  mocks.current.mockResolvedValue(current)
  mocks.plans.mockResolvedValue([plan])
  mocks.orders.mockResolvedValue(orderPage)
  mocks.order.mockResolvedValue(order)
  mocks.create.mockResolvedValue(order)
  mocks.pay.mockResolvedValue({ ...order, status: 'paid', paid_at: '2026-12-13T05:00:00.000000Z' })
  vi.mocked(uni.showModal).mockResolvedValue({ confirm: true, cancel: false, errMsg: '' })
})

describe('门店订阅页', () => {
  it('lets the store manager purchase a plan and activates only after the server confirms payment', async () => {
    mocks.current.mockResolvedValueOnce(current).mockResolvedValueOnce({
      status: 'active',
      active: true,
      plan: planSnapshot,
      started_at: '2026-12-13T05:00:00.000000Z',
      expires_at: '2027-12-13T05:00:00.000000Z',
      pending_order: null,
    })
    mocks.orders.mockResolvedValueOnce(orderPage).mockResolvedValueOnce({
      ...orderPage,
      data: [{ ...order, status: 'paid' }],
    })
    const wrapper = openPage()
    await flushPromises()
    await wrapper.findAll('button').find(button => button.text() === '购买套餐')!.trigger('click')
    await flushPromises()
    expect(mocks.create).toHaveBeenCalledWith(3, expect.stringMatching(/^[0-9a-f-]{36}$/))
    expect(mocks.pay).toHaveBeenCalledWith(22, true)
    expect(mocks.current).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('有效 · 年度套餐')
    wrapper.unmount()
  })

  it('allows ordinary employees to view subscription but not create orders or pay', async () => {
    mocks.role = ref('employee')
    const wrapper = openPage()
    await flushPromises()
    expect(wrapper.text()).toContain('店长可购买或续订')
    expect(wrapper.text()).not.toContain('购买套餐')
    expect(mocks.create).not.toHaveBeenCalled()
    expect(mocks.pay).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('resumes an existing failed order without creating a duplicate', async () => {
    const failedOrder = { ...order, status: 'failed' }
    mocks.current.mockResolvedValue({
      status: 'pending_payment',
      active: false,
      plan: null,
      started_at: null,
      expires_at: null,
      pending_order: { id: 22, status: 'failed' },
    })
    mocks.orders.mockResolvedValue({ ...orderPage, data: [failedOrder] })
    mocks.pay.mockResolvedValue(failedOrder)
    const wrapper = openPage()
    await flushPromises()
    expect(wrapper.text()).toContain('重试模拟支付')
    await wrapper.findAll('button').find(button => button.text() === '重试模拟支付')!.trigger('click')
    await flushPromises()
    expect(mocks.create).not.toHaveBeenCalled()
    expect(mocks.pay).toHaveBeenCalledWith(22, true)
    expect(wrapper.text()).toContain('支付失败')
    wrapper.unmount()
  })
})
