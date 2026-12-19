import type { OutfitGenerationInput, OutfitPlanItem } from '@/api/outfit'
import type { OutfitDraft } from './draft'
import { getWardrobeItem } from '@/api/wardrobe'

export interface PlanPiece {
  id: number
  image_ref: string | null
  category: string | null
  category_label: string | null
  color: string | null
  color_label: string | null
}

export function planInput(draft: OutfitDraft): OutfitGenerationInput {
  if (draft.occasionId === null)
    throw new Error('请选择本次场合')
  if (!draft.planGender)
    throw new Error('请选择男装或女装方案')
  return {
    source: 'store_wardrobe',
    occasion_id: draft.occasionId,
    plan_gender: draft.planGender,
    ...(draft.style.trim() ? { style: draft.style.trim() } : {}),
    ...(draft.seasonIds.length ? { season_ids: [...draft.seasonIds] } : {}),
    ...(draft.excludedColorIds.length ? { excluded_color_ids: [...draft.excludedColorIds] } : {}),
  }
}

export async function resolvePlanItems(items: OutfitPlanItem[], storeId?: number): Promise<PlanPiece[]> {
  const found = new Map<number, PlanPiece>()
  for (const id of items.map(item => item.garment_id)) {
    try {
      const { garment } = await getWardrobeItem(id)
      if (!garment.image_ref
        || (storeId !== undefined && garment.store_id !== undefined && garment.store_id !== null && garment.store_id !== storeId)) {
        throw new Error('方案中有衣物已失效或无权使用，请返回重新生成。')
      }
      found.set(id, {
        id,
        image_ref: garment.image_ref,
        category: garment.category,
        category_label: garment.category_label,
        color: garment.color,
        color_label: garment.color_label,
      })
    }
    catch (error) {
      const e = error as { code?: number, statusCode?: number, message?: string }
      if (e?.code === 404 || e?.statusCode === 404 || e?.code === 403 || e?.statusCode === 403)
        continue
      throw error
    }
  }
  if (found.size !== items.length)
    throw new Error('方案中有衣物已失效或无权使用，请返回重新生成。')
  return items.map(item => found.get(item.garment_id)!)
}
