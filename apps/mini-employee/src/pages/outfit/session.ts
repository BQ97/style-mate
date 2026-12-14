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
