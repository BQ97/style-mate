import { useBranchStore } from '@/store/branch'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'

export interface OutfitSessionScope {
  employeeId: number
  storeId: number
}

export interface OutfitSessionSnapshot extends OutfitSessionScope {
  accessToken: string
}

export interface MannequinTaskRecoveryRecord extends OutfitSessionScope {
  version: 1
  outfitId: number
  taskId: number
}

export interface TryOnTaskRecoveryRecord extends OutfitSessionScope {
  version: 1
  taskId: number
}

export interface PlanTaskRecoveryRecord extends OutfitSessionScope {
  version: 1
  taskId: number
  outfitId: number
  createUncertain: boolean
}

export interface OutfitTryOnRecoveryRecord extends OutfitSessionScope {
  version: 2
  outfitId: number
  taskId: number
}

export function getOutfitSessionSnapshot(): OutfitSessionSnapshot | null {
  const employeeId = Number(useUserStore().userInfo.userId)
  const storeId = Number(useBranchStore().currentBranch?.id)
  const accessToken = useTokenStore().validToken
  if (!Number.isSafeInteger(employeeId) || employeeId < 1
    || !Number.isSafeInteger(storeId) || storeId < 1
    || !accessToken) {
    return null
  }

  return { employeeId, storeId, accessToken }
}

export function getOutfitIdentityKey(): string {
  const employeeId = Number(useUserStore().userInfo.userId)
  const storeId = Number(useBranchStore().currentBranch?.id)
  const authenticated = Boolean(useTokenStore().validToken)
  return `${Number.isSafeInteger(employeeId) && employeeId > 0 ? employeeId : 0}:${Number.isSafeInteger(storeId) && storeId > 0 ? storeId : 0}:${authenticated ? 1 : 0}`
}

export function isSameOutfitSession(
  expected: OutfitSessionSnapshot,
  current: OutfitSessionSnapshot | null = getOutfitSessionSnapshot(),
): boolean {
  return current !== null
    && current.employeeId === expected.employeeId
    && current.storeId === expected.storeId
    && current.accessToken === expected.accessToken
}

export function getOutfitStorageKey(name: string, scope: OutfitSessionScope): string {
  return `outfit:v2:${name}:${scope.employeeId}:${scope.storeId}`
}

export function getMannequinTaskStorageKey(scope: OutfitSessionScope, outfitId: number): string {
  return `${getOutfitStorageKey('mannequin-task', scope)}:${outfitId}`
}

export function getTryOnTaskStorageKey(scope: OutfitSessionScope): string {
  return getOutfitStorageKey('try-on-task', scope)
}

export function getPlanTaskStorageKey(scope: OutfitSessionScope): string {
  return getOutfitStorageKey('plan-task', scope)
}

export function getOutfitTryOnStorageKey(scope: OutfitSessionScope, outfitId: number): string {
  return `${getOutfitStorageKey('try-on-recovery', scope)}:${outfitId}`
}

export function clearLegacyOutfitStorage() {
  const legacyPrefixes = [
    'outfit:selected-garments:',
    'outfit:last-generation:',
    'outfit:mannequin-task:',
  ]
  try {
    for (const key of uni.getStorageInfoSync().keys) {
      if (legacyPrefixes.some(prefix => key.startsWith(prefix)))
        uni.removeStorageSync(key)
    }
  }
  catch {}
}

export function createMannequinTaskRecoveryRecord(
  scope: OutfitSessionScope,
  outfitId: number,
  taskId: number,
): MannequinTaskRecoveryRecord {
  return { version: 1, employeeId: scope.employeeId, storeId: scope.storeId, outfitId, taskId }
}

export function parseMannequinTaskRecoveryRecord(
  value: unknown,
  scope: OutfitSessionScope,
  outfitId: number,
): number | null {
  if (!value || typeof value !== 'object')
    return null

  const record = value as Partial<MannequinTaskRecoveryRecord>
  if (record.version !== 1
    || record.employeeId !== scope.employeeId
    || record.storeId !== scope.storeId
    || record.outfitId !== outfitId
    || !Number.isSafeInteger(record.taskId)
    || (record.taskId ?? 0) < 1) {
    return null
  }

  return record.taskId as number
}

export function createTryOnTaskRecoveryRecord(
  scope: OutfitSessionScope,
  taskId: number,
): TryOnTaskRecoveryRecord {
  return { version: 1, employeeId: scope.employeeId, storeId: scope.storeId, taskId }
}

export function parseTryOnTaskRecoveryRecord(
  value: unknown,
  scope: OutfitSessionScope,
): number | null {
  if (!value || typeof value !== 'object')
    return null

  const record = value as Partial<TryOnTaskRecoveryRecord>
  if (record.version !== 1
    || record.employeeId !== scope.employeeId
    || record.storeId !== scope.storeId
    || !Number.isSafeInteger(record.taskId)
    || (record.taskId ?? 0) < 1) {
    return null
  }

  return record.taskId as number
}

function validNonNegativeId(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
}

export function createPlanTaskRecoveryRecord(
  scope: OutfitSessionScope,
  value: { taskId?: number, outfitId?: number, createUncertain?: boolean } = {},
): PlanTaskRecoveryRecord {
  return {
    version: 1,
    employeeId: scope.employeeId,
    storeId: scope.storeId,
    taskId: validNonNegativeId(value.taskId) ? value.taskId : 0,
    outfitId: validNonNegativeId(value.outfitId) ? value.outfitId : 0,
    createUncertain: value.createUncertain === true,
  }
}

export function parsePlanTaskRecoveryRecord(
  value: unknown,
  scope: OutfitSessionScope,
): PlanTaskRecoveryRecord | null {
  if (!value || typeof value !== 'object')
    return null
  const record = value as Partial<PlanTaskRecoveryRecord>
  if (record.version !== 1
    || record.employeeId !== scope.employeeId
    || record.storeId !== scope.storeId
    || !validNonNegativeId(record.taskId)
    || !validNonNegativeId(record.outfitId)) {
    return null
  }
  return createPlanTaskRecoveryRecord(scope, {
    taskId: record.taskId,
    outfitId: record.outfitId,
    createUncertain: record.createUncertain === true,
  })
}

export function readPlanTaskRecovery(scope: OutfitSessionScope): PlanTaskRecoveryRecord | null {
  try {
    return parsePlanTaskRecoveryRecord(uni.getStorageSync(getPlanTaskStorageKey(scope)), scope)
  }
  catch {
    return null
  }
}

export function writePlanTaskRecovery(scope: OutfitSessionScope, value: { taskId?: number, outfitId?: number, createUncertain?: boolean }) {
  try {
    uni.setStorageSync(getPlanTaskStorageKey(scope), createPlanTaskRecoveryRecord(scope, value))
  }
  catch {}
}

export function clearPlanTaskRecovery(scope: OutfitSessionScope) {
  try {
    uni.removeStorageSync(getPlanTaskStorageKey(scope))
  }
  catch {}
}

export function writeMannequinTaskRecovery(scope: OutfitSessionScope, outfitId: number, taskId: number) {
  try {
    uni.setStorageSync(
      getMannequinTaskStorageKey(scope, outfitId),
      createMannequinTaskRecoveryRecord(scope, outfitId, taskId),
    )
  }
  catch {}
}

export function readMannequinTaskRecovery(scope: OutfitSessionScope, outfitId: number): number {
  try {
    return parseMannequinTaskRecoveryRecord(
      uni.getStorageSync(getMannequinTaskStorageKey(scope, outfitId)),
      scope,
      outfitId,
    ) ?? 0
  }
  catch {
    return 0
  }
}

export function clearMannequinTaskRecovery(scope: OutfitSessionScope, outfitId: number) {
  try {
    uni.removeStorageSync(getMannequinTaskStorageKey(scope, outfitId))
  }
  catch {}
}

export function createOutfitTryOnRecoveryRecord(
  scope: OutfitSessionScope,
  outfitId: number,
  taskId: number,
): OutfitTryOnRecoveryRecord {
  return { version: 2, employeeId: scope.employeeId, storeId: scope.storeId, outfitId, taskId }
}

export function parseOutfitTryOnRecoveryRecord(
  value: unknown,
  scope: OutfitSessionScope,
  outfitId: number,
): number | null {
  if (!value || typeof value !== 'object')
    return null
  const record = value as Partial<OutfitTryOnRecoveryRecord>
  if (record.version !== 2
    || record.employeeId !== scope.employeeId
    || record.storeId !== scope.storeId
    || record.outfitId !== outfitId
    || !Number.isSafeInteger(record.taskId)
    || (record.taskId ?? 0) < 1) {
    return null
  }
  return record.taskId as number
}

export function writeOutfitTryOnRecovery(scope: OutfitSessionScope, outfitId: number, taskId: number) {
  try {
    uni.setStorageSync(
      getOutfitTryOnStorageKey(scope, outfitId),
      createOutfitTryOnRecoveryRecord(scope, outfitId, taskId),
    )
  }
  catch {}
}

export function readOutfitTryOnRecovery(scope: OutfitSessionScope, outfitId: number): number {
  try {
    return parseOutfitTryOnRecoveryRecord(
      uni.getStorageSync(getOutfitTryOnStorageKey(scope, outfitId)),
      scope,
      outfitId,
    ) ?? 0
  }
  catch {
    return 0
  }
}

export function clearOutfitTryOnRecovery(scope: OutfitSessionScope, outfitId: number) {
  try {
    uni.removeStorageSync(getOutfitTryOnStorageKey(scope, outfitId))
  }
  catch {}
}
