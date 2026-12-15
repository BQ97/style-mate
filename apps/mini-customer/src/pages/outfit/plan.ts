import type { PlanInput, PlanItem } from '@/api/outfit'
import type { OutfitDraft, SelectedPiece } from './draft'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'

export function planInput(draft: OutfitDraft): PlanInput {
  const occasion = draft.occasion.trim()
  if (!occasion)
    throw new Error('请填写本次场合代码')
  if (!draft.planGender)
    throw new Error('请选择男装或女装方案')
  const budget = draft.budget.trim()
  if (budget && (!Number.isFinite(Number(budget)) || Number(budget) < 0))
    throw new Error('请输入有效的预算上限')
  const seasons = draft.seasons.split(/[,，]/).map(s => s.trim()).filter(Boolean)
  const excluded = draft.excludedColors.split(/[,，]/).map(s => s.trim()).filter(Boolean)
  return {
    source: draft.source,
    occasion,
    plan_gender: draft.planGender,
    ...(draft.style.trim() ? { style: draft.style.trim() } : {}),
    ...(budget ? { budget_max: Number(budget) } : {}),
    ...(seasons.length ? { seasons } : {}),
    ...(excluded.length ? { excluded_colors: excluded } : {}),
    ...(draft.selected.length ? { garment_ids: draft.selected.map(item => item.id) } : {}),
  }
}

export async function resolvePlanItems(items: PlanItem[]): Promise<SelectedPiece[]> {
  const remaining = new Set(items.map(item => item.garment_id))
  const found = new Map<number, SelectedPiece>()
  for (const id of Array.from(remaining)) {
    try {
      const garment = await getWardrobeGarment(id)
      found.set(id, { id, kind: 'personal', category: garment.category, color: garment.color, image_ref: garment.image_ref, gender: garment.gender })
    }
    catch (error) {
      const e = error as { code?: number, statusCode?: number }
      if (e?.code !== 404 && e?.statusCode !== 404 && e?.code !== 403 && e?.statusCode !== 403)
        throw error
    }
  }
  found.forEach((_, id) => remaining.delete(id))
  if (remaining.size) {
    let page = 1
    let lastPage: number
    do {
      const result = await getProducts(page++)
      lastPage = result.lastPage
      for (const product of result.data) {
        if (remaining.delete(product.id))
          found.set(product.id, { id: product.id, kind: 'product', category: product.category, color: product.color, image_ref: product.image_ref, gender: product.gender })
      }
    } while (remaining.size && page <= lastPage)
  }
  if (remaining.size)
    throw new Error('方案中有衣物已失效或无权使用，请返回重新选品。')
  return items.map(item => found.get(item.garment_id)!)
}
