import type { Garment, GarmentAttributes } from '@/api/wardrobe'
import type { GarmentTaxonomy, TaxonomyOption } from '@/api/taxonomy'

export const garmentGenderLabels = { male: '男装', female: '女装', unisex: '男女皆可' } as const
export const topRoleLabels = { base: '仅单穿', inner: '可作内搭', outer: '可作外套', both: '内搭/外套皆可' } as const

export interface GarmentForm {
  category_id: number | null
  subcategory_id: number | null
  color_id: number | null
  secondary_color_id: number | null
  pattern_id: number | null
  gender: '' | keyof typeof garmentGenderLabels
  top_role: '' | keyof typeof topRoleLabels
  season_ids: number[]
  occasion_ids: number[]
  notes: string
}

export function garmentForm(garment?: Garment): GarmentForm {
  return {
    category_id: garment?.category_id ?? null,
    subcategory_id: garment?.subcategory_id ?? null,
    color_id: garment?.color_id ?? null,
    secondary_color_id: garment?.secondary_color_id ?? null,
    pattern_id: garment?.pattern_id ?? null,
    gender: garment?.gender ?? '',
    top_role: garment?.top_role ?? '',
    season_ids: [...(garment?.season_ids ?? [])],
    occasion_ids: [...(garment?.occasion_ids ?? [])],
    notes: garment?.notes ?? '',
  }
}

function validIdList(ids: number[], options: TaxonomyOption[], label: string) {
  if (new Set(ids).size !== ids.length || ids.some(id => !options.some(option => option.id === id)))
    throw new Error(`所选${label}已停用，请重新选择`)
}

function validOptionalId(id: number | null, options: TaxonomyOption[], label: string) {
  if (id !== null && !options.some(option => option.id === id))
    throw new Error(`所选${label}已停用，请重新选择`)
}

export function formAttributes(form: GarmentForm, imageRef: string | null, taxonomy: GarmentTaxonomy): GarmentAttributes {
  if (form.category_id === null)
    throw new Error('请选择分类')
  const category = taxonomy.categories.find(item => item.id === form.category_id)
  if (!category)
    throw new Error('所选分类已停用，请重新选择')
  if (form.subcategory_id !== null && !category.subcategories.some(option => option.id === form.subcategory_id))
    throw new Error('所选二级分类不属于当前分类，请重新选择')
  validOptionalId(form.color_id, taxonomy.colors, '主色')
  validOptionalId(form.secondary_color_id, taxonomy.colors, '辅色')
  validOptionalId(form.pattern_id, taxonomy.patterns, '图案')
  validIdList(form.season_ids, taxonomy.seasons, '季节')
  validIdList(form.occasion_ids, taxonomy.occasions, '场合')
  const topRole = form.top_role || null
  if (topRole && category.code !== 'tops' && category.code !== 'outerwear')
    throw new Error('上身穿着角色仅适用于上衣和外套')
  if (form.notes.trim().length > 5000)
    throw new Error('备注不能超过 5000 个字符')
  return {
    image_ref: imageRef,
    category_id: category.id,
    subcategory_id: form.subcategory_id,
    color_id: form.color_id,
    secondary_color_id: form.secondary_color_id,
    pattern_id: form.pattern_id,
    gender: form.gender || null,
    top_role: topRole,
    season_ids: [...form.season_ids],
    occasion_ids: [...form.occasion_ids],
    notes: form.notes.trim() || null,
  }
}

export function changedAttributes(current: GarmentAttributes, original: GarmentAttributes): Partial<GarmentAttributes> {
  const changes: Partial<GarmentAttributes> = {}
  for (const key of Object.keys(current) as (keyof GarmentAttributes)[]) {
    if (JSON.stringify(current[key]) !== JSON.stringify(original[key]))
      Object.assign(changes, { [key]: current[key] })
  }
  if ('subcategory_id' in changes)
    changes.category_id = current.category_id
  return changes
}
