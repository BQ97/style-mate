import type { Garment, WardrobePage } from '@/api/wardrobe'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createWardrobeState, garmentDetailUrl, wardrobeError } from './wardrobe-state'

function item(id: number): Garment {
  return {
    id,
    customer_id: 1,
    store_id: null,
    image_ref: null,
    category: 'tops',
    category_id: 1,
    category_label: '上衣',
    subcategory: null,
    subcategory_id: null,
    subcategory_label: null,
    color: null,
    color_id: null,
    color_label: null,
    secondary_color: null,
    secondary_color_id: null,
    secondary_color_label: null,
    pattern: null,
    pattern_id: null,
    pattern_label: null,
    gender: null,
    top_role: null,
    seasons: [],
    season_ids: [],
    season_labels: [],
    occasions: [],
    occasion_ids: [],
    occasion_labels: [],
    source: 'manual',
    notes: null,
  }
}
function page(current: number, ids: number[], last = 2): WardrobePage {
  return { current_page: current, per_page: 20, last_page: last, total: 3, data: ids.map(item) }
}
function deferred<T>() {
  let resolve!: (value: T) => void
  const promise = new Promise<T>((r) => {
    resolve = r
  })
  return { promise, resolve }
}

describe('wardrobe pagination', () => {
  it('paginates without duplicate requests or cards and retries a failed next page', async () => {
    const fetch = vi.fn().mockResolvedValueOnce(page(1, [1, 2])).mockRejectedValueOnce(new Error('网络失败')).mockResolvedValueOnce(page(2, [2, 3]))
    const store = createWardrobeState(() => 'token', fetch)
    await store.refresh({ category_id: 3, color_id: 2 })
    await store.loadMore()
    expect(store.state.error).toBe('网络失败')
    expect(store.state.items.map(x => x.id)).toEqual([1, 2])
    await Promise.all([store.loadMore(), store.loadMore()])
    expect(store.state.items.map(x => x.id)).toEqual([1, 2, 3])
    expect(fetch).toHaveBeenCalledTimes(3)
    expect(fetch).toHaveBeenLastCalledWith(2, 20, { category_id: 3, color_id: 2 })
    await store.loadMore()
    expect(fetch).toHaveBeenCalledTimes(3)
    store.dispose()
  })
  it('discards stale filter and session responses and refreshes from page one', async () => {
    const session = ref('first')
    const old = deferred<WardrobePage>()
    const switched = deferred<WardrobePage>()
    const fetch = vi.fn().mockReturnValueOnce(old.promise).mockReturnValueOnce(switched.promise).mockResolvedValueOnce(page(1, [3], 1))
    const store = createWardrobeState(() => session.value, fetch)
    const first = store.refresh({ category_id: 3 })
    const second = store.refresh({ category_id: 4 })
    old.resolve(page(1, [1]))
    await first
    expect(store.state.items).toEqual([])
    session.value = 'second'
    switched.resolve(page(1, [2]))
    await second
    expect(store.state.items).toEqual([])
    await store.refresh({})
    expect(fetch).toHaveBeenLastCalledWith(1, 20, {})
    expect(store.state.items.map(x => x.id)).toEqual([3])
    session.value = ''
    expect(store.state.items).toEqual([])
    await store.loadMore()
    expect(store.state.error).toContain('登录')
    store.dispose()
  })
  it('routes to the requested detail and distinguishes permission and missing errors', () => {
    expect(garmentDetailUrl(42)).toBe('/pages/wardrobe/detail?id=42')
    expect(wardrobeError({ code: 404 })).toContain('已删除')
    expect(wardrobeError({ statusCode: 403 })).toContain('无权')
    expect(wardrobeError({ type: 'auth' })).toContain('登录')
  })
})
