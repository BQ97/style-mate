import { effectScope, reactive, watch } from 'vue'
import { getProducts } from '@/api/styling'
import type { GarmentGender, TopRole } from '@/api/wardrobe'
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
  category?: string | null
  subcategory?: string | null
  top_role?: TopRole | null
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
  else if (draft.selected.length < 4)
    draft.selected.push(piece)
  else
    throw new Error('最多选择 4 件衣物')
}

type Legwear = 'pants' | 'skirt' | 'hosiery' | 'unknown'

function legwear(piece: SelectedPiece): Legwear {
  const category = piece.category
  const subcategory = piece.subcategory?.toLowerCase().replace(/[\s_-]/g, '')
  if (['bottoms', 'accessories'].includes(category ?? '') && ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery', '丝袜', '裤袜', '长筒袜', '长筒丝袜', '连裤袜', '打底袜'].includes(subcategory ?? ''))
    return 'hosiery'
  if (category === 'bottoms') {
    if (['pants', 'pant', 'trousers', 'trouser', 'jeans', 'shorts', 'leggings', 'legging', 'slacks', 'chinos', 'joggers', 'sweatpants', 'culottes', '裤子', '长裤', '短裤', '牛仔裤', '阔腿裤', '运动裤', '休闲裤', '西裤', '打底裤', '紧身裤', '喇叭裤', '铅笔裤', '工装裤', '背带裤', '五分裤', '七分裤', '九分裤', '安全裤', '卫裤', '沙滩裤', '灯笼裤', '哈伦裤', '裤装'].includes(subcategory ?? ''))
      return 'pants'
    if (['skirt', 'skirts', 'miniskirt', 'midiskirt', 'maxiskirt', '半身裙', '半裙', '短裙', '中裙', '长裙', '中长裙', '中长半身裙', '长半身裙', '短半身裙', '迷你裙', '百褶裙', 'a字裙', '包臀裙', '伞裙', '直筒裙', '铅笔裙', '牛仔裙', '纱裙', '高腰裙', '开叉裙', '蛋糕裙', '鱼尾裙', '蓬蓬裙'].includes(subcategory ?? ''))
      return 'skirt'
  }
  return 'unknown'
}

export interface SelectionComposition {
  complete: boolean
  message: string
}

export function selectionComposition(pieces: SelectedPiece[], planGender: PlanGender | ''): SelectionComposition {
  if (!planGender)
    return { complete: false, message: '先选择男装或女装方案类型。' }
  if (pieces.length === 0)
    return { complete: false, message: '可不手动选品；如选择，请覆盖完整穿搭。' }
  if (pieces.length > 4 || new Set(pieces.map(piece => piece.id)).size !== pieces.length)
    return { complete: false, message: '方案最多 4 件衣物，且不能重复选择同一件。' }
  if (pieces.some(piece => !isPieceCompatible(piece, planGender)))
    return { complete: false, message: '有衣物不适用于当前方案类型。' }

  const dresses = pieces.filter(piece => piece.category === 'dresses')
  const uppers = pieces.filter(piece => piece.category === 'tops' || piece.category === 'outerwear')
  const hosiery = pieces.filter(piece => legwear(piece) === 'hosiery')
  const legs = pieces.filter(piece => piece.category === 'bottoms' && legwear(piece) !== 'hosiery')
  if (pieces.some(piece => !piece.category))
    return { complete: false, message: '部分衣物类型待确认，无法判断组合是否完整。' }
  if (dresses.length) {
    if (dresses.length !== 1 || uppers.length || legs.length || hosiery.length > 1 || hosiery.some(piece => legwear(piece) !== 'hosiery') || pieces.length !== 1 + hosiery.length || planGender !== 'female')
      return { complete: false, message: '连衣裙可单穿，或搭配丝袜；不与其他上身或裤裙组合。' }
    return { complete: true, message: '连衣裙组合完整。' }
  }
  if (!uppers.length || uppers.length > 2 || legs.length !== 1 || hosiery.length > 1 || pieces.length !== uppers.length + legs.length + hosiery.length)
    return { complete: false, message: '需要完整上身和一种合法下身；女装半身裙可搭配丝袜，外套须搭配内搭。' }
  const leg = legwear(legs[0])
  if (leg === 'unknown' || (leg === 'skirt' && planGender !== 'female') || (hosiery.length && (leg !== 'skirt' || planGender !== 'female' || legwear(hosiery[0]) !== 'hosiery')))
    return { complete: false, message: '下身类型不适用于当前方案，丝袜不能单独作为下身。' }
  if (uppers.length === 1) {
    const role = uppers[0].top_role
    return role === 'base' || role === 'inner' || role === 'both'
      ? { complete: true, message: '上身与下身组合完整。' }
      : { complete: false, message: role === 'outer' ? '外套不能单独成套，请补充内搭。' : '上身穿着角色待确认。' }
  }
  const canInner = (piece: SelectedPiece) => piece.top_role === 'inner' || piece.top_role === 'both'
  const canOuter = (piece: SelectedPiece) => piece.top_role === 'outer' || piece.top_role === 'both'
  if ((canInner(uppers[0]) && canOuter(uppers[1])) || (canInner(uppers[1]) && canOuter(uppers[0])))
    return { complete: true, message: '内搭与外套组合完整。' }
  return { complete: false, message: '两件上身衣物须分别承担内搭和外套角色。' }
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
      valid.set(piece.id, { id: garment.id, kind: 'personal', category_id: garment.category_id, category_label: garment.category_label, color_id: garment.color_id, color_label: garment.color_label, image_ref: garment.image_ref, gender: garment.gender, category: garment.category, subcategory: garment.subcategory, top_role: garment.top_role })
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
          valid.set(product.id, { id: product.id, kind: 'product', category_id: product.category_id, category_label: product.category_label, color_id: product.color_id, color_label: product.color_label, image_ref: product.image_ref, gender: product.gender, category: product.category, subcategory: product.subcategory, top_role: product.top_role })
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
