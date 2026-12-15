import { describe, expect, it } from 'vitest'
import { resolveOutfitRoleLabels } from './outfit-roles'

describe('resolveOutfitRoleLabels', () => {
  it('shows a single top as worn alone', () => {
    expect(resolveOutfitRoleLabels([
      { category: 'outerwear', top_role: 'both' },
      { category: 'bottoms', top_role: null },
    ])).toEqual(['单穿', null])
  })

  it('distinguishes inner and outer layers in a four piece outfit', () => {
    expect(resolveOutfitRoleLabels([
      { category: 'tops', top_role: 'both' },
      { category: 'outerwear', top_role: 'outer' },
      { category: 'bottoms', top_role: null },
      { category: 'accessories', top_role: null },
    ])).toEqual(['内搭', '外套', null, null])
  })

  it('uses the later top as outer when both tops support either role', () => {
    expect(resolveOutfitRoleLabels([
      { category: 'tops', top_role: 'both' },
      { category: 'outerwear', top_role: 'both' },
      { category: 'bottoms', top_role: null },
    ])).toEqual(['内搭', '外套', null])
  })
})
