import type { RecognitionResult, RecognitionStatus, RecognitionTask } from '@/api/recognition'
import { effectScope, reactive, watch } from 'vue'
import { isPublicImagePath } from '@/api/customer-image'
import { createRecognitionTask, getRecognitionTask } from '@/api/recognition'

const STORAGE_KEY = 'wardrobe-recognition-task'
interface SavedTask {
  owner: number
  taskId: number
  imageRef: string
}
let cleanupInstalled = false
function recognitionError(error: unknown): string {
  if (error && typeof error === 'object') {
    if ('type' in error && error.type === 'auth')
      return '登录已失效，请重新登录'
    if (('code' in error && (error.code === 403 || error.code === 404))
      || ('statusCode' in error && (error.statusCode === 403 || error.statusCode === 404))) {
      return '识别任务不存在或无权查看'
    }
    if ('message' in error && typeof error.message === 'string')
      return error.message
  }
  return '识别请求失败'
}
export function ensureRecognitionSessionCleanup(getIdentity: () => { token: string, owner: number }) {
  if (cleanupInstalled)
    return
  cleanupInstalled = true
  effectScope(true).run(() => {
    watch(() => [getIdentity().token, getIdentity().owner] as const, ([token, owner], [previousToken, previousOwner]) => {
      if ((previousToken && token !== previousToken) || (previousOwner && owner !== previousOwner)) {
        try {
          uni.removeStorageSync(STORAGE_KEY)
        }
        catch {
          console.warn('本机数据清理失败')
        }
      }
    }, { flush: 'sync' })
  })
}
function validSaved(value: unknown): value is SavedTask {
  if (!value || typeof value !== 'object' || Array.isArray(value))
    return false
  const task = value as Record<string, unknown>
  return Number.isSafeInteger(task.owner) && Number(task.owner) > 0
    && Number.isSafeInteger(task.taskId) && Number(task.taskId) > 0 && isPublicImagePath(task.imageRef)
}

export function createRecognitionState(getIdentity: () => { token: string, owner: number }, onResult: (result: RecognitionResult, imageRef: string) => void) {
  const state = reactive({ taskId: 0, imageRef: '', status: '' as RecognitionStatus | '', creating: false, queryPaused: false, error: '', storageWarning: '', result: null as RecognitionResult | null })
  let generation = 0
  let pollGeneration = 0
  let timer: ReturnType<typeof setTimeout> | undefined
  let visible = false
  let attempts = 0
  let appliedTask = 0
  const same = (identity: { token: string, owner: number }) => {
    const now = getIdentity()
    return !!identity.token && identity.owner > 0 && identity.token === now.token && identity.owner === now.owner
  }
  function stopPolling() {
    pollGeneration++
    if (timer)
      clearTimeout(timer)
    timer = undefined
  }
  function removeSaved() {
    try {
      uni.removeStorageSync(STORAGE_KEY)
    }
    catch {
      state.storageWarning = '无法清除本机任务记录'
    }
  }
  function clear() {
    generation++
    stopPolling()
    removeSaved()
    appliedTask = 0
    Object.assign(state, { taskId: 0, imageRef: '', status: '', creating: false, queryPaused: false, error: '', result: null })
  }
  function persist(owner: number) {
    try {
      uni.setStorageSync(STORAGE_KEY, { owner, taskId: state.taskId, imageRef: state.imageRef })
      state.storageWarning = ''
    }
    catch {
      removeSaved()
      state.storageWarning = '本机任务保存失败，退出后可能无法恢复；若清理失败可能显示旧任务'
    }
  }
  async function poll() {
    const identity = { ...getIdentity() }
    const taskId = state.taskId
    if (!visible || !taskId || !same(identity))
      return
    stopPolling()
    const pollId = pollGeneration
    try {
      const task: RecognitionTask = await getRecognitionTask(taskId)
      if (pollId !== pollGeneration || !visible || !same(identity) || taskId !== state.taskId)
        return
      state.status = task.status
      state.queryPaused = false
      state.error = task.status === 'failed' ? (task.error_message || '识别失败，请重试或手动录入') : ''
      if (task.status === 'succeeded' && task.result && appliedTask !== taskId) {
        appliedTask = taskId
        state.result = task.result
        onResult(task.result, state.imageRef)
      }
      if (task.status === 'pending' || task.status === 'processing') {
        attempts++
        if (attempts >= 60) {
          state.queryPaused = true
          state.error = '等待时间较长，自动查询已暂停；可继续查询当前任务'
          return
        }
        timer = setTimeout(() => void poll(), 2000)
      }
    }
    catch (error) {
      if (pollId === pollGeneration && visible && same(identity)) {
        state.queryPaused = true
        state.error = `${recognitionError(error)}，自动查询已暂停；可继续查询当前任务`
      }
    }
  }
  async function start(imageRef: string) {
    const identity = { ...getIdentity() }
    if (state.creating)
      return
    if (!same(identity)) {
      state.error = '请先登录并加载个人资料后重试'
      return
    }
    if (!isPublicImagePath(imageRef)) {
      state.error = '请先选择并上传单件衣物照片'
      return
    }
    const current = ++generation
    stopPolling()
    state.creating = true
    state.queryPaused = false
    state.error = ''
    try {
      const task = await createRecognitionTask(imageRef)
      if (current !== generation || !same(identity))
        return
      Object.assign(state, { taskId: task.task_id, imageRef, status: task.status })
      appliedTask = 0
      attempts = 0
      persist(identity.owner)
      if (visible)
        void poll()
    }
    catch (error) {
      if (current === generation && same(identity))
        state.error = `${recognitionError(error)}；如网络中断，可用同一图片重试`
    }
    finally {
      if (current === generation)
        state.creating = false
    }
  }
  function attach(task: { task_id: number, status: RecognitionStatus }, imageRef: string) {
    const identity = { ...getIdentity() }
    if (!same(identity) || !isPublicImagePath(imageRef)) {
      state.error = '任务创建结果无法确认，请重试'
      return
    }
    generation++
    stopPolling()
    Object.assign(state, { taskId: task.task_id, imageRef, status: task.status, creating: false, queryPaused: false, error: '', result: null })
    appliedTask = 0
    attempts = 0
    persist(identity.owner)
    if (visible)
      void poll()
  }
  function show() {
    visible = true
    const identity = { ...getIdentity() }
    if (!same(identity))
      return
    if (!state.taskId) {
      try {
        const saved: unknown = uni.getStorageSync(STORAGE_KEY)
        if (validSaved(saved) && saved.owner === identity.owner) {
          Object.assign(state, { taskId: saved.taskId, imageRef: saved.imageRef })
        }
        else if (saved) {
          removeSaved()
        }
      }
      catch {
        state.storageWarning = '无法读取本机任务记录'
      }
    }
    if (state.taskId) {
      attempts = 0
      void poll()
    }
  }
  function hide() {
    visible = false
    stopPolling()
  }
  function resume() {
    attempts = 0
    state.queryPaused = false
    state.error = ''
    void poll()
  }
  return { state, start, attach, show, hide, resume, clear }
}
