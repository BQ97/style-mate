export interface EmployeeStoreCacheScope {
  employeeId: number
  storeId: number
}

function isValidScope(scope: EmployeeStoreCacheScope): boolean {
  return Number.isSafeInteger(scope.employeeId) && scope.employeeId > 0
    && Number.isSafeInteger(scope.storeId) && scope.storeId > 0
}

/** Remove persisted employee data that was scoped to a store the employee can no longer access. */
export function clearEmployeeStoreCaches(scope: EmployeeStoreCacheScope | null): void {
  if (!scope || !isValidScope(scope))
    return

  const outfitKeyPattern = new RegExp(`^outfit:v2:[^:]+:${scope.employeeId}:${scope.storeId}(?::|$)`)
  try {
    for (const key of uni.getStorageInfoSync().keys) {
      if (outfitKeyPattern.test(key))
        uni.removeStorageSync(key)
    }

    // Wardrobe recognition has one legacy recovery key; its value still carries
    // employee and store scope, so remove it only when it belongs to this scope.
    const recovery = uni.getStorageSync('employeeWardrobeRecognitionTask')
    if (recovery && typeof recovery === 'object'
      && 'employeeId' in recovery && recovery.employeeId === scope.employeeId
      && 'branchId' in recovery && String(recovery.branchId) === String(scope.storeId)) {
      uni.removeStorageSync('employeeWardrobeRecognitionTask')
    }
  }
  catch {
    // Cache cleanup must never block loss of store access.
  }
}
