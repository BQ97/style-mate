import { effectScope, reactive, watch } from 'vue'
import { getProducts } from '@/api/styling'
import type { GarmentGender } from '@/api/wardrobe'
import { getWardrobeGarment } from '@/api/wardrobe'

export type OutfitSource = 'personal_wardrobe' | 'store_products' | 'mixed'
export type PlanGender = 'male' | 'female'
export const planGenderLabels: Record<PlanGender, string> = { male: '男装', female: '女装' }
export interface SelectedPiece {
  id: number
  kind: 'personal' | 'product'
  category_id: number
  category_label: string
  color_id: number | null
  color_label: string | null
  image_ref: string | null
  gender: GarmentGender | null
}
export interface OutfitDraft {
  occasionId: number | null
  planGender: PlanGender | ''
  style: string
  seasonIds: number[]
  budget: string
  excludedColorIds: number[]
  source: OutfitSource
  selected: SelectedPiece[]
}

function emptyDraft(): OutfitDraft {
  return { occasionId: null, planGender: '', style: '', seasonIds: [], budget: '', excludedColorIds: [], source: 'personal_wardrobe', selected: [] }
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
  else if (!isPieceCompatible(piece, draft.planGender))
    throw new Error('该衣物不适用于当前方案类型')
  else if (draft.selected.length < 20)
    draft.selected.push(piece)
  else
    throw new Error('最多选择 20 件衣物')
}

export function isPieceCompatible(piece: Pick<SelectedPiece, 'gender'>, planGender: PlanGender | '') {
  if (!planGender)
    return true

  return piece.gender === 'unisex' || piece.gender === planGender
}

export function setPlanGender(planGender: PlanGender) {
  draft.planGender = planGender
  const before = draft.selected.length
  draft.selected = draft.selected.filter(item => isPieceCompatible(item, planGender))

  return before - draft.selected.length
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
      valid.set(piece.id, { id: garment.id, kind: 'personal', category_id: garment.category_id, category_label: garment.category_label, color_id: garment.color_id, color_label: garment.color_label, image_ref: garment.image_ref, gender: garment.gender })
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
          valid.set(product.id, { id: product.id, kind: 'product', category_id: product.category_id, category_label: product.category_label, color_id: product.color_id, color_label: product.color_label, image_ref: product.image_ref, gender: product.gender })
      }
    } while (page <= lastPage && products.some(item => !valid.has(item.id)))
  }
  if (!session || session !== getSession() || current.selected.length !== selected.length || selected.some((item, index) => current.selected[index] !== item))
    throw new Error('登录状态或选品已变化，请重新检查')
  current.selected = selected.flatMap((item) => {
    const piece = valid.get(item.id)
    return piece && isPieceCompatible(piece, current.planGender) ? [piece] : []
  })
  return selected.length - current.selected.length
}
