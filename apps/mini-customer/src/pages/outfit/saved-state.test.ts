import { describe, expect, it, vi } from 'vitest'
import type { SavedDetail } from '@/api/saved-outfits'
import { outfitSource, readTask, snapshotReason, taskKey } from './saved-state'

describe('saved outfit display and recovery', () => {
  it('uses the original snapshot id for reasons even after the garment is deleted', () => {
    const detail = { outfit: { conditions: { source: 'mixed', generated_reasons: [{ garment_id: 3, reason: '协调' }] }, service_id: null } } as unknown as SavedDetail
    expect(outfitSource(detail)).toBe('个人衣橱和门店商品')
    expect(snapshotReason(detail, 3)).toBe('协调')
    expect(snapshotReason(detail, 4)).toBe('')
  })
  it('derives source from snapshots when saved conditions omit it', () => {
    const detail = { outfit: { conditions: null, service_id: null }, items: [{ item_snapshot: { source: 'store_product' } }, { item_snapshot: { source: 'manual' } }] } as unknown as SavedDetail
    expect(outfitSource(detail)).toBe('个人衣橱和门店商品')
  })
  it('isolates task recovery by owner and outfit and rejects invalid stored ids', () => {
    const storage: Record<string, unknown> = { [taskKey(1, 8)]: 12, [taskKey(2, 8)]: '12' }
    vi.stubGlobal('uni', { getStorageSync: (key: string) => storage[key] })
    expect(readTask(1, 8)).toBe(12)
    expect(readTask(2, 8)).toBe(0)
    expect(readTask(1, 9)).toBe(0)
    vi.unstubAllGlobals()
  })
})
