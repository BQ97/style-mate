import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useTokenStore } from './token'
import { useUserStore } from './user'

interface TaskRecord {
  taskId: number
  outfitId: number
  createUncertain: boolean
}

function record(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}
function validOwner(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}
function validId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
}
function taskRecord(value: unknown): TaskRecord {
  const item = record(value) ? value : {}
  return {
    taskId: validId(item.taskId) ? item.taskId : 0,
    outfitId: validId(item.outfitId) ? item.outfitId : 0,
    createUncertain: item.createUncertain === true,
  }
}
function restore(value: string) {
  const data: unknown = JSON.parse(value)
  const records: Record<string, TaskRecord> = {}
  if (record(data) && record(data.records)) {
    for (const [key, item] of Object.entries(data.records)) {
      const owner = Number(key)
      if (validOwner(owner) && String(owner) === key && record(item))
        records[key] = taskRecord(item)
    }
  }
  else if (record(data) && validOwner(data.ownerId)) {
    records[String(data.ownerId)] = taskRecord(data)
  }
  return { records }
}

export const useOutfitTaskStore = defineStore('outfit-task', () => {
  const records = ref<Record<string, TaskRecord>>({})
  const token = useTokenStore()
  const user = useUserStore()
  const ownerId = computed(() => token.hasLogin && token.validToken && validOwner(user.userInfo?.id) ? user.userInfo.id : 0)
  const current = computed(() => ownerId.value ? taskRecord(records.value[String(ownerId.value)]) : taskRecord(null))
  function update(patch: Partial<TaskRecord>) {
    if (!ownerId.value)
      return
    records.value = { ...records.value, [String(ownerId.value)]: { ...current.value, ...patch } }
  }
  const taskId = computed({ get: () => current.value.taskId, set: (value: number) => update({ taskId: validId(value) ? value : 0 }) })
  const outfitId = computed({ get: () => current.value.outfitId, set: (value: number) => update({ outfitId: validId(value) ? value : 0 }) })
  const createUncertain = computed({ get: () => current.value.createUncertain, set: (value: boolean) => update({ createUncertain: value === true }) })
  function setTaskId(value: number) {
    update({ taskId: validId(value) ? value : 0 })
  }
  function setOutfitId(value: number) {
    update({ outfitId: validId(value) ? value : 0 })
  }
  function setCreateUncertain(value: boolean) {
    update({ createUncertain: value === true })
  }
  function bind(owner: number) {
    return validOwner(owner) && owner === ownerId.value
  }
  return { records, ownerId, taskId, outfitId, createUncertain, setTaskId, setOutfitId, setCreateUncertain, bind }
}, { persist: { paths: ['records'], serializer: { serialize: JSON.stringify, deserialize: restore } } })
