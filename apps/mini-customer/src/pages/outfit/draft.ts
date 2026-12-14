import { effectScope, reactive, watch } from 'vue'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'

export type OutfitSource = 'personal_wardrobe' | 'store_products' | 'mixed'
export interface SelectedPiece {
  id: number
  kind: 'personal' | 'product'
  category: string
  color: string | null
  image_ref: string | null
}
export interface OutfitDraft {
  occasion: string
  style: string
  seasons: string
  budget: string
  excludedColors: string
  source: OutfitSource
  selected: SelectedPiece[]
}

function emptyDraft(): OutfitDraft {
  return { occasion: '', style: '', seasons: '', budget: '', excludedColors: '', source: 'personal_wardrobe', selected: [] }
}

const draft = reactive<OutfitDraft>(emptyDraft())
let owner = ''
let bound = false

export function outfitDraft(session: string, getSession?: () => string) {
  if (!bound && getSession) {
    bound = true
    effectScope(true).run(() => {
      watch(getSession, value => outfitDraft(value), { flush: 'sync' })
    })
  }
  if (!session || owner !== session) {
    Object.assign(draft, emptyDraft())
    owner = session
  }
  return draft
}

export function clearOutfitDraft() {
  Object.assign(draft, emptyDraft())
}

export function toggleSelection(piece: SelectedPiece) {
  const index = draft.selected.findIndex(item => item.id === piece.id)
  if (index >= 0)
    draft.selected.splice(index, 1)
  else if (draft.selected.length < 20)
    draft.selected.push(piece)
  else
    throw new Error('最多选择 20 件衣物')
}

export function setSource(source: OutfitSource) {
  draft.source = source
  draft.selected = draft.selected.filter(item => source === 'mixed' || (source === 'personal_wardrobe' ? item.kind === 'personal' : item.kind === 'product'))
}

export async function validateSelection(current: OutfitDraft, session: string, getSession: () => string) {
  const selected = [...current.selected]
  const personal = selected.filter(item => item.kind === 'personal')
  const products = selected.filter(item => item.kind === 'product')
  const valid = new Map<number, SelectedPiece>()
  for (const piece of personal) {
    try {
      const garment = await getWardrobeGarment(piece.id)
      valid.set(piece.id, { id: garment.id, kind: 'personal', category: garment.category, color: garment.color, image_ref: garment.image_ref })
    }
    catch (error) {
      const e = error as { statusCode?: number, code?: number }
      if (e?.statusCode !== 403 && e?.statusCode !== 404 && e?.code !== 403 && e?.code !== 404)
        throw error
    }
  }
  if (products.length) {
    let page = 1
    let lastPage = 1
    do {
      const result = await getProducts(page++)
      lastPage = result.lastPage
      for (const product of result.data) {
        if (products.some(item => item.id === product.id))
          valid.set(product.id, { id: product.id, kind: 'product', category: product.category, color: product.color, image_ref: product.image_ref })
      }
    } while (page <= lastPage && products.some(item => !valid.has(item.id)))
  }
  if (!session || session !== getSession() || current.selected.length !== selected.length || selected.some((item, index) => current.selected[index] !== item))
    throw new Error('登录状态或选品已变化，请重新检查')
  current.selected = selected.flatMap(item => valid.has(item.id) ? [valid.get(item.id)!] : [])
  return selected.length - current.selected.length
}
