import type { PlanInput, PlanItem } from '@/api/outfit'
import type { OutfitDraft, SelectedPiece } from './draft'
import { getWardrobeGarment } from '@/api/wardrobe'

export function planInput(draft: OutfitDraft): PlanInput {
  if (draft.occasionId === null)
    throw new Error('请选择本次场合')
  if (!draft.planGender)
    throw new Error('请选择男装或女装方案')
  return {
    source: 'personal_wardrobe',
    occasion_id: draft.occasionId,
    plan_gender: draft.planGender,
    ...(draft.style.trim() ? { style: draft.style.trim() } : {}),
    ...(draft.seasonIds.length ? { season_ids: [...draft.seasonIds] } : {}),
    ...(draft.excludedColorIds.length ? { excluded_color_ids: [...draft.excludedColorIds] } : {}),
  }
}

export async function resolvePlanItems(items: PlanItem[]): Promise<SelectedPiece[]> {
  const found = new Map<number, SelectedPiece>()
  for (const id of items.map(item => item.garment_id)) {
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
  if (found.size !== items.length)
    throw new Error('方案中有衣物已失效或无权使用，请返回重新生成。')
  return items.map(item => found.get(item.garment_id)!)
}
