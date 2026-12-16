import { httpGet } from '@/http/http'

export interface TaxonomyOption {
  id: number
  code: string
  label: string
}

export interface TaxonomyCategory extends TaxonomyOption {
  subcategories: TaxonomyOption[]
}

export interface GarmentTaxonomyVersion {
  id: number
  number: number
  published_at: string | null
}

export interface GarmentTaxonomy {
  version: GarmentTaxonomyVersion | null
  categories: TaxonomyCategory[]
  colors: TaxonomyOption[]
  patterns: TaxonomyOption[]
  seasons: TaxonomyOption[]
  occasions: TaxonomyOption[]
}

export interface TaxonomySnapshot {
  category: string | null
  category_id: number | null
  category_label: string | null
  subcategory: string | null
  subcategory_id: number | null
  subcategory_label: string | null
  color: string | null
  color_id: number | null
  color_label: string | null
  secondary_color: string | null
  secondary_color_id: number | null
  secondary_color_label: string | null
  pattern: string | null
  pattern_id: number | null
  pattern_label: string | null
  seasons: string[]
  season_ids: number[]
  season_labels: string[]
  occasions: string[]
  occasion_ids: number[]
  occasion_labels: string[]
}

function invalidTaxonomy(): Error {
  return new Error('衣物分类规则响应格式无效')
}

function parseOption(value: unknown): TaxonomyOption {
  if (!value || typeof value !== 'object' || Array.isArray(value))
    throw invalidTaxonomy()
  const option = value as Record<string, unknown>
  if (typeof option.id !== 'number' || !Number.isSafeInteger(option.id) || option.id <= 0
    || typeof option.code !== 'string' || option.code.trim() === ''
    || typeof option.label !== 'string' || option.label.trim() === '') {
    throw invalidTaxonomy()
  }
  return { id: option.id, code: option.code, label: option.label }
}

function parseOptions(value: unknown): TaxonomyOption[] {
  if (!Array.isArray(value))
    throw invalidTaxonomy()
  return value.map(parseOption)
}

function snapshotRef(
  value: Record<string, unknown>,
  idKey: string,
  codeKey: string,
  labelKey: string,
  required = false,
): [number | null, string | null, string | null] {
  const id = value[idKey]
  const code = value[codeKey]
  const label = value[labelKey]
  if (id === null) {
    if (code !== null || label !== null || required)
      throw invalidTaxonomy()
    return [null, null, null]
  }
  if (typeof id !== 'number' || !Number.isSafeInteger(id) || id <= 0
    || typeof code !== 'string' || code.trim() === ''
    || typeof label !== 'string' || label.trim() === '') {
    throw invalidTaxonomy()
  }
  return [id, code, label]
}

function snapshotList(value: Record<string, unknown>, idsKey: string, codesKey: string, labelsKey: string) {
  const ids = value[idsKey]
  const codes = value[codesKey]
  const labels = value[labelsKey]
  if (!Array.isArray(ids) || !Array.isArray(codes) || !Array.isArray(labels)
    || !ids.every(id => typeof id === 'number' && Number.isSafeInteger(id) && id > 0)
    || !codes.every(code => typeof code === 'string' && code.trim() !== '')
    || !labels.every(label => typeof label === 'string' && label.trim() !== '')
    || ids.length !== codes.length || codes.length !== labels.length
    || new Set(ids).size !== ids.length) {
    throw invalidTaxonomy()
  }
  return { ids: [...ids] as number[], codes: [...codes] as string[], labels: [...labels] as string[] }
}

export function parseTaxonomySnapshot(value: unknown, options: { requireCategory?: boolean } = {}): TaxonomySnapshot {
  if (!value || typeof value !== 'object' || Array.isArray(value))
    throw invalidTaxonomy()
  const record = value as Record<string, unknown>
  const category = snapshotRef(record, 'category_id', 'category', 'category_label', options.requireCategory)
  const subcategory = snapshotRef(record, 'subcategory_id', 'subcategory', 'subcategory_label')
  const color = snapshotRef(record, 'color_id', 'color', 'color_label')
  const secondaryColor = snapshotRef(record, 'secondary_color_id', 'secondary_color', 'secondary_color_label')
  const pattern = snapshotRef(record, 'pattern_id', 'pattern', 'pattern_label')
  const seasons = snapshotList(record, 'season_ids', 'seasons', 'season_labels')
  const occasions = snapshotList(record, 'occasion_ids', 'occasions', 'occasion_labels')
  return {
    category: category[1],
    category_id: category[0],
    category_label: category[2],
    subcategory: subcategory[1],
    subcategory_id: subcategory[0],
    subcategory_label: subcategory[2],
    color: color[1],
    color_id: color[0],
    color_label: color[2],
    secondary_color: secondaryColor[1],
    secondary_color_id: secondaryColor[0],
    secondary_color_label: secondaryColor[2],
    pattern: pattern[1],
    pattern_id: pattern[0],
    pattern_label: pattern[2],
    seasons: seasons.codes,
    season_ids: seasons.ids,
    season_labels: seasons.labels,
    occasions: occasions.codes,
    occasion_ids: occasions.ids,
    occasion_labels: occasions.labels,
  }
}

export function parseGarmentTaxonomy(value: unknown): GarmentTaxonomy {
  if (!value || typeof value !== 'object' || Array.isArray(value))
    throw invalidTaxonomy()
  const taxonomy = value as Record<string, unknown>
  const versionValue = taxonomy.version
  let version: GarmentTaxonomyVersion | null = null
  if (versionValue !== null) {
    if (!versionValue || typeof versionValue !== 'object' || Array.isArray(versionValue))
      throw invalidTaxonomy()
    const record = versionValue as Record<string, unknown>
    const publishedAt = record.published_at === null
      ? null
      : typeof record.published_at === 'string' ? record.published_at : undefined
    if (typeof record.id !== 'number' || !Number.isSafeInteger(record.id) || record.id <= 0
      || typeof record.number !== 'number' || !Number.isFinite(record.number)
      || publishedAt === undefined) {
      throw invalidTaxonomy()
    }
    version = { id: record.id, number: record.number, published_at: publishedAt }
  }
  if (!Array.isArray(taxonomy.categories))
    throw invalidTaxonomy()
  const categories = taxonomy.categories.map((value) => {
    const category = parseOption(value)
    const subcategories = (value as Record<string, unknown>).subcategories
    if (!Array.isArray(subcategories))
      throw invalidTaxonomy()
    return { ...category, subcategories: parseOptions(subcategories) }
  })
  return {
    version,
    categories,
    colors: parseOptions(taxonomy.colors),
    patterns: parseOptions(taxonomy.patterns),
    seasons: parseOptions(taxonomy.seasons),
    occasions: parseOptions(taxonomy.occasions),
  }
}

export async function getGarmentTaxonomy(): Promise<GarmentTaxonomy> {
  const response = await httpGet<{ taxonomy?: unknown }>('/api/customer/system/taxonomy', undefined, undefined, { hideErrorToast: true })
  return parseGarmentTaxonomy(response?.taxonomy)
}

export function taxonomyOptionLabel(options: TaxonomyOption[], id: number | null | undefined): string | null {
  if (id === null || id === undefined)
    return null
  return options.find(option => option.id === id)?.label ?? null
}
