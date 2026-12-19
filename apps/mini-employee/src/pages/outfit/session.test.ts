import { describe, expect, it } from 'vitest'
import {
  createMannequinTaskRecoveryRecord,
  createOutfitTryOnRecoveryRecord,
  createPlanTaskRecoveryRecord,
  createTryOnTaskRecoveryRecord,
  getMannequinTaskStorageKey,
  getOutfitStorageKey,
  getOutfitTryOnStorageKey,
  getPlanTaskStorageKey,
  getTryOnTaskStorageKey,
  isSameOutfitSession,
  parseMannequinTaskRecoveryRecord,
  parseOutfitTryOnRecoveryRecord,
  parsePlanTaskRecoveryRecord,
  parseTryOnTaskRecoveryRecord,
} from './session'

const employeeScope = { employeeId: 17, storeId: 4 }

describe('outfit session scoping', () => {
  it('creates distinct persistent keys for each employee and store', () => {
    const key = getOutfitStorageKey('selected-garments', employeeScope)

    expect(key).not.toBe(getOutfitStorageKey('selected-garments', { employeeId: 18, storeId: 4 }))
    expect(key).not.toBe(getOutfitStorageKey('selected-garments', { employeeId: 17, storeId: 5 }))
    expect(getMannequinTaskStorageKey(employeeScope, 91)).toContain(':17:4:91')
    expect(getTryOnTaskStorageKey(employeeScope)).not.toBe(getTryOnTaskStorageKey({ employeeId: 18, storeId: 4 }))
    expect(getTryOnTaskStorageKey(employeeScope)).not.toBe(getTryOnTaskStorageKey({ employeeId: 17, storeId: 5 }))
  })

  it('restores a task only when its saved employee, store, outfit and version all match', () => {
    const record = createMannequinTaskRecoveryRecord(employeeScope, 91, 203)

    expect(parseMannequinTaskRecoveryRecord(record, employeeScope, 91)).toBe(203)
    expect(parseMannequinTaskRecoveryRecord(record, { employeeId: 18, storeId: 4 }, 91)).toBeNull()
    expect(parseMannequinTaskRecoveryRecord(record, { employeeId: 17, storeId: 5 }, 91)).toBeNull()
    expect(parseMannequinTaskRecoveryRecord(record, employeeScope, 92)).toBeNull()
    expect(parseMannequinTaskRecoveryRecord({ ...record, version: 0 }, employeeScope, 91)).toBeNull()
  })

  it('restores a try-on task only for the employee and store that created it', () => {
    const record = createTryOnTaskRecoveryRecord(employeeScope, 203)

    expect(parseTryOnTaskRecoveryRecord(record, employeeScope)).toBe(203)
    expect(parseTryOnTaskRecoveryRecord(record, { employeeId: 18, storeId: 4 })).toBeNull()
    expect(parseTryOnTaskRecoveryRecord(record, { employeeId: 17, storeId: 5 })).toBeNull()
    expect(parseTryOnTaskRecoveryRecord({ ...record, version: 0 }, employeeScope)).toBeNull()
    expect(parseTryOnTaskRecoveryRecord({ ...record, taskId: 0 }, employeeScope)).toBeNull()
  })

  it('rejects late responses from a replaced login session', () => {
    const original = { ...employeeScope, accessToken: 'old-session-token' }

    expect(isSameOutfitSession(original, original)).toBe(true)
    expect(isSameOutfitSession(original, { ...original, accessToken: 'new-session-token' })).toBe(false)
    expect(isSameOutfitSession(original, { ...original, storeId: 5 })).toBe(false)
    expect(isSameOutfitSession(original, null)).toBe(false)
  })

  it('scopes plan task recovery by employee and store', () => {
    const record = createPlanTaskRecoveryRecord(employeeScope, { taskId: 31, outfitId: 77, createUncertain: true })
    expect(getPlanTaskStorageKey(employeeScope)).not.toBe(getPlanTaskStorageKey({ employeeId: 18, storeId: 4 }))
    expect(parsePlanTaskRecoveryRecord(record, employeeScope)).toEqual(record)
    expect(parsePlanTaskRecoveryRecord(record, { employeeId: 18, storeId: 4 })).toBeNull()
    expect(parsePlanTaskRecoveryRecord(record, { employeeId: 17, storeId: 5 })).toBeNull()
    expect(parsePlanTaskRecoveryRecord({ ...record, taskId: -1 }, employeeScope)).toBeNull()
  })

  it('scopes try-on recovery by employee, store and outfit', () => {
    const record = createOutfitTryOnRecoveryRecord(employeeScope, 91, 203)
    expect(getOutfitTryOnStorageKey(employeeScope, 91)).toContain(':17:4:91')
    expect(parseOutfitTryOnRecoveryRecord(record, employeeScope, 91)).toBe(203)
    expect(parseOutfitTryOnRecoveryRecord(record, employeeScope, 92)).toBeNull()
    expect(parseOutfitTryOnRecoveryRecord(record, { employeeId: 18, storeId: 4 }, 91)).toBeNull()
    expect(parseOutfitTryOnRecoveryRecord({ ...record, version: 1 }, employeeScope, 91)).toBeNull()
  })
})
