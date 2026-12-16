import type { PlanInput, PlanItem } from '@/api/outfit'
import type { OutfitDraft, SelectedPiece } from './draft'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'

export function planInput(draft: OutfitDraft): PlanInput {
  if (draft.occasionId === null)
    throw new Error('请选择本次场合')
  if (!draft.planGender)
    throw new Error('请选择男装或女装方案')
  const budget = draft.budget.trim()
  if (budget && (!Number.isFinite(Number(budget)) || Number(budget) < 0))
    throw new Error('请输入有效的预算上限')
  return {
    source: draft.source,
    occasion_id: draft.occasionId,
    plan_gender: draft.planGender,
    ...(draft.style.trim() ? { style: draft.style.trim() } : {}),
    ...(budget ? { budget_max: Number(budget) } : {}),
    ...(draft.seasonIds.length ? { season_ids: [...draft.seasonIds] } : {}),
    ...(draft.excludedColorIds.length ? { excluded_color_ids: [...draft.excludedColorIds] } : {}),
    ...(draft.selected.length ? { garment_ids: draft.selected.map(item => item.id) } : {}),
  }
}

export async function resolvePlanItems(items: PlanItem[]): Promise<SelectedPiece[]> {
  const remaining = new Set(items.map(item => item.garment_id))
  const found = new Map<number, SelectedPiece>()
  for (const id of Array.from(remaining)) {
    try {
      const garment = await getWardrobeGarment(id)
      found.set(id, { id, kind: 'personal', category_id: garment.category_id, category_label: garment.category_label, color_id: garment.color_id, color_label: garment.color_label, image_ref: garment.image_ref, gender: garment.gender })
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
          found.set(product.id, { id: product.id, kind: 'product', category_id: product.category_id, category_label: product.category_label, color_id: product.color_id, color_label: product.color_label, image_ref: product.image_ref, gender: product.gender })
      }
    } while (remaining.size && page <= lastPage)
  }
  if (remaining.size)
    throw new Error('方案中有衣物已失效或无权使用，请返回重新选品。')
  return items.map(item => found.get(item.garment_id)!)
}
