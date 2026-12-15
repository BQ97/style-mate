import type { Garment, GarmentAttributes } from '@/api/wardrobe'

export const garmentGenderLabels = { male: '男装', female: '女装', unisex: '男女皆可' } as const
export const topRoleLabels = { base: '仅单穿', inner: '可作内搭', outer: '可作外套', both: '内搭/外套皆可' } as const

export interface GarmentForm {
  category: string
  subcategory: string
  color: string
  secondary_color: string
  pattern: string
  gender: '' | keyof typeof garmentGenderLabels
  top_role: '' | keyof typeof topRoleLabels
  seasons: string
  occasions: string
  notes: string
}

export function garmentForm(garment?: Garment): GarmentForm {
  return {
    category: garment?.category ?? '',
    subcategory: garment?.subcategory ?? '',
    color: garment?.color ?? '',
    secondary_color: garment?.secondary_color ?? '',
    pattern: garment?.pattern ?? '',
    gender: garment?.gender ?? '',
    top_role: garment?.top_role ?? '',
    seasons: garment?.seasons.join(', ') ?? '',
    occasions: garment?.occasions.join(', ') ?? '',
    notes: garment?.notes ?? '',
  }
}

export function formAttributes(form: GarmentForm, imageRef: string | null): GarmentAttributes {
  const category = form.category.trim()
  if (!category)
    throw new Error('请填写分类编码')
  const field = (value: string, label: string, max: number) => {
    const text = value.trim()
    if (text.length > max)
      throw new Error(`${label}不能超过 ${max} 个字符`)
    return text || null
  }
  const list = (value: string, label: string, max: number) => value.split(/[,，]/)
    .map(item => item.trim())
    .filter(Boolean)
    .map(item => field(item, label, max)!)
  field(category, '分类', 50)
  const gender = form.gender || null
  const topRole = form.top_role || null
  if (topRole && category !== 'tops' && category !== 'outerwear')
    throw new Error('上身穿着角色仅适用于上衣和外套')
  return {
    image_ref: imageRef,
    category,
    subcategory: field(form.subcategory, '二级分类', 100),
    color: field(form.color, '主色', 50),
    secondary_color: field(form.secondary_color, '辅色', 50),
    pattern: field(form.pattern, '图案', 100),
    gender,
    top_role: topRole,
    seasons: list(form.seasons, '季节', 50),
    occasions: list(form.occasions, '场合', 100),
    notes: field(form.notes, '备注', 5000),
  }
}

export function changedAttributes(current: GarmentAttributes, original: GarmentAttributes): Partial<GarmentAttributes> {
  const changes: Partial<GarmentAttributes> = {}
  for (const key of Object.keys(current) as (keyof GarmentAttributes)[]) {
    if (JSON.stringify(current[key]) !== JSON.stringify(original[key]))
      Object.assign(changes, { [key]: current[key] })
  }
  if ('subcategory' in changes)
    changes.category = current.category
  return changes
}
