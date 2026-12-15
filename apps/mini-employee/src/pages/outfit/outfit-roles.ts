import type { TopRole } from '@/api/outfit'

export type OutfitRoleLabel = '单穿' | '内搭' | '外套'

export interface OutfitRoleItem {
  category: string | null
  top_role: TopRole | null
}

/**
 * Resolve the role each top garment actually performs in one outfit.
 */
export function resolveOutfitRoleLabels(items: OutfitRoleItem[]): Array<OutfitRoleLabel | null> {
  const topIndexes: number[] = []

  items.forEach((item, index) => {
    if (['tops', 'outerwear'].includes(item.category ?? '') && item.top_role)
      topIndexes.push(index)
  })

  const labels: Array<OutfitRoleLabel | null> = items.map(() => null)

  if (topIndexes.length === 1) {
    labels[topIndexes[0]] = '单穿'
    return labels
  }

  if (topIndexes.length !== 2)
    return labels

  const [firstIndex, secondIndex] = topIndexes
  const firstRole = items[firstIndex].top_role
  const secondRole = items[secondIndex].top_role
  const firstCanOuter = firstRole === 'outer' || firstRole === 'both'
  const secondCanOuter = secondRole === 'outer' || secondRole === 'both'
  const firstCanInner = firstRole === 'inner' || firstRole === 'both'
  const secondCanInner = secondRole === 'inner' || secondRole === 'both'

  let outerIndex = secondIndex

  if (firstCanOuter && !secondCanOuter)
    outerIndex = firstIndex
  else if (!firstCanOuter && secondCanOuter)
    outerIndex = secondIndex
  else if (firstCanInner && !secondCanInner)
    outerIndex = secondIndex
  else if (!firstCanInner && secondCanInner)
    outerIndex = firstIndex

  labels[outerIndex] = '外套'
  labels[outerIndex === firstIndex ? secondIndex : firstIndex] = '内搭'

  return labels
}
