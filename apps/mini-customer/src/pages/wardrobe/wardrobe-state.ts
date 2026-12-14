import type { Garment, WardrobeFilters, WardrobePage } from '@/api/wardrobe'
import { reactive, watch } from 'vue'

export function wardrobeError(error: unknown): string {
  if (error && typeof error === 'object') {
    if ('type' in error && error.type === 'auth')
      return '请先登录后查看衣橱'
    if (('code' in error && error.code === 403) || ('statusCode' in error && error.statusCode === 403))
      return '无权查看此衣物'
    if (('code' in error && error.code === 404) || ('statusCode' in error && error.statusCode === 404))
      return '衣物不存在或已删除'
    if ('message' in error && typeof error.message === 'string')
      return error.message
  }
  return '加载失败，请重试'
}

export function createWardrobeState(getSession: () => string, fetchPage: (page: number, perPage: number, filters: WardrobeFilters) => Promise<WardrobePage>) {
  const state = reactive({ items: [] as Garment[], filters: {} as WardrobeFilters, page: 0, lastPage: 1, total: 0, loading: false, error: '' })
  let revision = 0
  function clear() {
    revision++
    Object.assign(state, { items: [], page: 0, lastPage: 1, total: 0, loading: false, error: '' })
  }
  const stop = watch(getSession, clear, { flush: 'sync' })
  async function loadMore() {
    const session = getSession()
    if (!session) {
      clear()
      state.error = '请先登录后查看衣橱'
      return
    }
    if (state.loading || state.page >= state.lastPage)
      return
    const id = revision
    const page = state.page + 1
    const filters = { ...state.filters }
    state.loading = true
    state.error = ''
    try {
      const result = await fetchPage(page, 20, filters)
      if (id !== revision || session !== getSession())
        return
      const seen = new Set(state.items.map(item => item.id))
      state.items.push(...result.data.filter((item) => {
        if (seen.has(item.id))
          return false
        seen.add(item.id)
        return true
      }))
      state.page = page
      state.lastPage = result.last_page
      state.total = result.total
    }
    catch (error) {
      if (id === revision && session === getSession())
        state.error = wardrobeError(error)
    }
    finally {
      if (id === revision)
        state.loading = false
    }
  }
  function refresh(filters: WardrobeFilters = state.filters) {
    clear()
    state.filters = { ...filters }
    return loadMore()
  }
  function dispose() {
    clear()
    stop()
  }
  return { state, loadMore, refresh, dispose }
}

export function garmentDetailUrl(id: number) {
  return `/pages/wardrobe/detail?id=${id}`
}
