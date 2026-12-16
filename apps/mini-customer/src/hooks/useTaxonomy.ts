import type { GarmentTaxonomy } from '@/api/taxonomy'
import { reactive } from 'vue'
import { getGarmentTaxonomy } from '@/api/taxonomy'

function taxonomyError(error: unknown): string {
  if (error && typeof error === 'object') {
    if ('type' in error && error.type === 'auth')
      return '登录已失效，请重新登录'
    if ('message' in error && typeof error.message === 'string' && error.message)
      return error.message
  }
  return '衣物分类规则加载失败，请稍后重试'
}

export function createTaxonomyState(getToken: () => string) {
  const state = reactive({
    data: null as GarmentTaxonomy | null,
    loading: false,
    error: '',
  })
  let generation = 0
  let loadedToken = ''
  let running: Promise<void> | null = null

  async function load(force = false) {
    const token = getToken()
    if (!token)
      return
    if (!force && state.data && loadedToken === token)
      return
    if (running)
      return running
    const current = ++generation
    const request = (async () => {
      state.loading = true
      state.error = ''
      try {
        const data = await getGarmentTaxonomy()
        if (current !== generation)
          return
        state.data = data
        loadedToken = token
      }
      catch (error) {
        if (current !== generation)
          return
        state.error = taxonomyError(error)
      }
      finally {
        if (current === generation)
          state.loading = false
      }
    })()
    running = request
    void request.finally(() => {
      if (running === request)
        running = null
    })
    return request
  }

  function reset() {
    generation++
    loadedToken = ''
    state.data = null
    state.loading = false
    state.error = ''
    running = null
  }

  return { state, load, reset }
}

export function useTaxonomy(getToken: () => string) {
  return createTaxonomyState(getToken)
}
