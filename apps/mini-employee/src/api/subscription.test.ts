import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  createSubscriptionOrder,
  getSubscriptionCurrent,
  getSubscriptionOrder,
  listSubscriptionOrders,
  listSubscriptionPlans,
  simulateSubscriptionPayment,
} from './subscription'

const http = vi.hoisted(() => ({ httpGet: vi.fn(), httpPost: vi.fn() }))
vi.mock('@/http/http', () => http)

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
const snapshot = {
  plan_id: 3,
  code: 'annual',
  name: '年度套餐',
  duration_label: '一年',
  duration_days: 365,
  benefits: ['搭配生成', '假人图', '试穿'],
  display_price: '999.00',
  currency: 'CNY',
}
const order = {
  id: 22,
  status: 'pending',
  amount: '999.00',
  currency: 'CNY',
  plan: snapshot,
  paid_at: null,
  created_at: '2026-12-13T04:00:00.000000Z',
  is_simulated: true,
}

beforeEach(() => vi.resetAllMocks())

describe('employee subscription API', () => {
  it('reads current membership, published plans and paginated order snapshots', async () => {
    http.httpGet
      .mockResolvedValueOnce({
        status: 'pending_payment',
        active: false,
        plan: null,
        started_at: null,
        expires_at: null,
        pending_order: { id: 22, status: 'pending' },
      })
      .mockResolvedValueOnce([plan])
      .mockResolvedValueOnce({ current_page: 1, last_page: 1, data: [order] })
    expect(await getSubscriptionCurrent()).toMatchObject({ status: 'pending_payment', pending_order: { id: 22 } })
    expect(await listSubscriptionPlans()).toEqual([plan])
    expect(await listSubscriptionOrders()).toMatchObject({ data: [{ id: 22, plan: { plan_id: 3 } }] })
    expect(http.httpGet).toHaveBeenNthCalledWith(1, '/employee/subscription')
    expect(http.httpGet).toHaveBeenNthCalledWith(2, '/employee/subscription/plans')
    expect(http.httpGet).toHaveBeenNthCalledWith(3, '/employee/subscription/orders', { current_page: 1, per_page: 10 })
  })

  it('creates an idempotent order and confirms simulated payment through employee routes', async () => {
    http.httpPost.mockResolvedValueOnce(order).mockResolvedValueOnce({ ...order, status: 'paid', paid_at: '2026-12-13T05:00:00.000000Z' })
    expect(await createSubscriptionOrder(3, 'a62d08e8-1c76-4f89-9d6f-7347d53296a6')).toMatchObject({ id: 22, status: 'pending' })
    expect(await simulateSubscriptionPayment(22, true)).toMatchObject({ id: 22, status: 'paid' })
    expect(http.httpPost).toHaveBeenNthCalledWith(1, '/employee/subscription/orders', {
      plan_id: 3,
      idempotency_key: 'a62d08e8-1c76-4f89-9d6f-7347d53296a6',
    })
    expect(http.httpPost).toHaveBeenNthCalledWith(2, '/employee/subscription/orders/22/simulate-payment', { simulate_success: true })
  })

  it('rejects malformed, non-simulated and mismatched order results', async () => {
    http.httpGet.mockResolvedValueOnce({ ...order, id: 23 })
    await expect(getSubscriptionOrder(22)).rejects.toThrow('编号不匹配')
    http.httpPost.mockResolvedValueOnce({ ...order, is_simulated: false })
    await expect(createSubscriptionOrder(3, 'key')).rejects.toThrow('响应格式无效')
    http.httpPost.mockResolvedValueOnce({ ...order, plan: { ...snapshot, plan_id: 4 } })
    await expect(createSubscriptionOrder(3, 'key')).rejects.toThrow('套餐不匹配')
  })
})
