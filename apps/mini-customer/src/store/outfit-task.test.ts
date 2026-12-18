import { createPinia, setActivePinia } from 'pinia'
import { createPersistedState } from 'pinia-plugin-persistedstate'
import { createApp } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { handleAuthenticationExpired } from '@/utils/auth'
import { useTokenStore } from './token'
import { useUserStore } from './user'
import { useOutfitTaskStore } from './outfit-task'

vi.mock('@/utils/toLoginPage', () => ({ toLoginPage: Object.assign(vi.fn(), { flush: vi.fn() }) }))
function install(storage: Map<string, string>) {
  const pinia = createPinia()
  pinia.use(createPersistedState({ storage: {
    getItem: key => storage.get(key) || null,
    setItem: (key, value) => { storage.set(key, value) },
  } }))
  createApp({}).use(pinia)
  setActivePinia(pinia)
  return { token: useTokenStore(), user: useUserStore(), task: useOutfitTaskStore() }
}
function login(state: ReturnType<typeof install>, id: number, token: string) {
  state.token.setAccessToken(token)
  state.user.setUserInfo({ id, name: null, nickname: null, mobile: null, gender: null })
}

describe('local outfit task recovery', () => {
  it('survives a real 401 and restart, stays hidden while logged out, and isolates accounts', () => {
    const storage = new Map<string, string>()
    const state = install(storage)
    login(state, 12, 'first-token')
    state.task.setTaskId(4)
    state.task.setOutfitId(9)
    state.task.setCreateUncertain(true)
    state.task.setTryOnTaskId(7)
    state.task.setTryOnOutfitId(3)
    state.task.$persist()

    expect(handleAuthenticationExpired({ statusCode: 401, requestToken: 'first-token', showToast: false })).toBe(true)
    expect([state.task.ownerId, state.task.taskId, state.task.outfitId, state.task.createUncertain, state.task.tryOnTaskId, state.task.tryOnOutfitId]).toEqual([0, 0, 0, false, 0, 0])
    expect(state.task.bind(0)).toBe(false)
    state.task.setTaskId(99)
    state.task.$persist()

    const restored = install(storage)
    expect([restored.task.ownerId, restored.task.taskId]).toEqual([0, 0])
    login(restored, 13, 'other-token')
    expect([restored.task.ownerId, restored.task.taskId, restored.task.outfitId, restored.task.tryOnTaskId, restored.task.tryOnOutfitId]).toEqual([13, 0, 0, 0, 0])
    restored.task.setTaskId(7)
    restored.task.$persist()
    login(restored, 12, 'new-token')
    expect([restored.task.ownerId, restored.task.taskId, restored.task.outfitId, restored.task.createUncertain, restored.task.tryOnTaskId, restored.task.tryOnOutfitId]).toEqual([12, 4, 9, true, 7, 3])
    login(restored, 13, 'other-new-token')
    expect(restored.task.taskId).toBe(7)
    expect([restored.task.tryOnTaskId, restored.task.tryOnOutfitId]).toEqual([0, 0])
  })
  it('migrates the previous single-account storage without exposing it before authentication', () => {
    const storage = new Map([['outfit-task', JSON.stringify({ ownerId: 12, taskId: 4, outfitId: 9, createUncertain: true })]])
    const state = install(storage)
    expect([state.task.ownerId, state.task.taskId]).toEqual([0, 0])
    login(state, 13, 'other')
    expect(state.task.taskId).toBe(0)
    login(state, 12, 'owner')
    expect([state.task.taskId, state.task.outfitId, state.task.createUncertain, state.task.tryOnTaskId, state.task.tryOnOutfitId]).toEqual([4, 9, true, 0, 0])
    state.task.$persist()
    expect(JSON.parse(storage.get('outfit-task') || '{}')).toEqual({ records: { 12: { taskId: 4, outfitId: 9, createUncertain: true, tryOnTaskId: 0, tryOnOutfitId: 0 } } })
  })
})
