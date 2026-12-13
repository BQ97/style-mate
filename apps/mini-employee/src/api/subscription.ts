import { httpGet, httpPost } from '@/http/http'

export type SubscriptionOrderStatus = 'pending' | 'failed' | 'paid'

export interface SubscriptionPlan {
  id: number
  code: string
  name: string
  description: string | null
  duration_label: string
  duration_days: number
  benefits: string[]
  display_price: string
  currency: string
}

export interface SubscriptionOrder {
  id: number
  status: SubscriptionOrderStatus
  amount: string
  currency: string
  plan: SubscriptionPlanSnapshot
  paid_at: string | null
  created_at: string
  is_simulated: true
}

export interface SubscriptionPlanSnapshot extends Omit<SubscriptionPlan, 'id'> {
  plan_id: number
}

export interface SubscriptionCurrent {
  status: 'none' | 'pending_payment' | 'active' | 'expired'
  active: boolean
  plan: SubscriptionPlanSnapshot | null
  started_at: string | null
  expires_at: string | null
  pending_order: { id: number, status: 'pending' | 'failed' } | null
}

export interface SubscriptionOrderPage {
  current_page: number
  last_page: number
  data: SubscriptionOrder[]
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function isId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

function parsePlan(value: unknown): SubscriptionPlan {
  if (!isRecord(value) || !isId(value.id)
    || typeof value.code !== 'string' || typeof value.name !== 'string'
    || !(value.description === null || typeof value.description === 'string')
    || typeof value.duration_label !== 'string' || !isId(value.duration_days)
    || !Array.isArray(value.benefits) || !value.benefits.every(benefit => typeof benefit === 'string')
    || typeof value.display_price !== 'string' || typeof value.currency !== 'string') {
    throw new Error('订阅套餐响应格式无效')
  }
  return {
    id: value.id,
    code: value.code,
    name: value.name,
    description: typeof value.description === 'string' ? value.description : null,
    duration_label: value.duration_label,
    duration_days: value.duration_days,
    benefits: value.benefits,
    display_price: value.display_price,
    currency: value.currency,
  }
}

function parsePlanSnapshot(value: unknown): SubscriptionPlanSnapshot {
  if (!isRecord(value) || !isId(value.plan_id)
    || typeof value.code !== 'string' || typeof value.name !== 'string'
    || !(value.description === undefined || value.description === null || typeof value.description === 'string')
    || typeof value.duration_label !== 'string' || !isId(value.duration_days)
    || !Array.isArray(value.benefits) || !value.benefits.every(benefit => typeof benefit === 'string')
    || typeof value.display_price !== 'string' || typeof value.currency !== 'string') {
    throw new Error('订阅套餐快照响应格式无效')
  }
  return {
    plan_id: value.plan_id,
    code: value.code,
    name: value.name,
    description: typeof value.description === 'string' ? value.description : null,
    duration_label: value.duration_label,
    duration_days: value.duration_days,
    benefits: value.benefits,
    display_price: value.display_price,
    currency: value.currency,
  }
}

function parseOrder(value: unknown): SubscriptionOrder {
  if (!isRecord(value) || !isId(value.id)
    || !['pending', 'failed', 'paid'].includes(String(value.status))
    || typeof value.amount !== 'string' || typeof value.currency !== 'string'
    || !(value.paid_at === null || typeof value.paid_at === 'string')
    || typeof value.created_at !== 'string' || value.is_simulated !== true) {
    throw new Error('订阅订单响应格式无效')
  }
  return {
    id: value.id,
    status: value.status as SubscriptionOrderStatus,
    amount: value.amount,
    currency: value.currency,
    plan: parsePlanSnapshot(value.plan),
    paid_at: typeof value.paid_at === 'string' ? value.paid_at : null,
    created_at: value.created_at,
    is_simulated: true,
  }
}

export async function getSubscriptionCurrent(): Promise<SubscriptionCurrent> {
  const value = await httpGet<unknown>('/employee/subscription')
  if (!isRecord(value) || !['none', 'pending_payment', 'active', 'expired'].includes(String(value.status))
    || typeof value.active !== 'boolean'
    || !(value.plan === null || isRecord(value.plan))
    || !(value.started_at === null || typeof value.started_at === 'string')
    || !(value.expires_at === null || typeof value.expires_at === 'string')) {
    throw new Error('门店订阅状态响应格式无效')
  }
  let pendingOrder: SubscriptionCurrent['pending_order'] = null
  if (value.pending_order !== null) {
    if (!isRecord(value.pending_order) || !isId(value.pending_order.id)
      || !['pending', 'failed'].includes(String(value.pending_order.status))) {
      throw new Error('待支付订单响应格式无效')
    }
    pendingOrder = { id: value.pending_order.id, status: value.pending_order.status as 'pending' | 'failed' }
  }
  return {
    status: value.status as SubscriptionCurrent['status'],
    active: value.active,
    plan: value.plan === null ? null : parsePlanSnapshot(value.plan),
    started_at: typeof value.started_at === 'string' ? value.started_at : null,
    expires_at: typeof value.expires_at === 'string' ? value.expires_at : null,
    pending_order: pendingOrder,
  }
}

export async function listSubscriptionPlans(): Promise<SubscriptionPlan[]> {
  const value = await httpGet<unknown>('/employee/subscription/plans')
  if (!Array.isArray(value))
    throw new Error('订阅套餐列表响应格式无效')
  return value.map(parsePlan)
}

export async function listSubscriptionOrders(currentPage = 1): Promise<SubscriptionOrderPage> {
  const value = await httpGet<unknown>('/employee/subscription/orders', { current_page: currentPage, per_page: 10 })
  if (!isRecord(value) || !isId(value.current_page) || !isId(value.last_page) || !Array.isArray(value.data))
    throw new Error('订阅订单列表响应格式无效')
  return { current_page: value.current_page, last_page: value.last_page, data: value.data.map(parseOrder) }
}

export async function getSubscriptionOrder(orderId: number): Promise<SubscriptionOrder> {
  const order = parseOrder(await httpGet<unknown>(`/employee/subscription/orders/${orderId}`))
  if (order.id !== orderId)
    throw new Error('订阅订单编号不匹配')
  return order
}

export async function createSubscriptionOrder(planId: number, idempotencyKey: string): Promise<SubscriptionOrder> {
  const order = parseOrder(await httpPost<unknown>('/employee/subscription/orders', {
    plan_id: planId,
    idempotency_key: idempotencyKey,
  }))
  if (order.plan.plan_id !== planId)
    throw new Error('订阅订单套餐不匹配')
  return order
}

export async function simulateSubscriptionPayment(orderId: number, succeed: boolean): Promise<SubscriptionOrder> {
  const order = parseOrder(await httpPost<unknown>(`/employee/subscription/orders/${orderId}/simulate-payment`, {
    simulate_success: succeed,
  }))
  if (order.id !== orderId)
    throw new Error('订阅订单编号不匹配')
  return order
}
