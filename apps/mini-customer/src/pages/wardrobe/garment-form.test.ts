import type { GarmentTaxonomy } from '@/api/taxonomy'
import { describe, expect, it } from 'vitest'
import { changedAttributes, formAttributes, garmentForm } from './garment-form'

const taxonomy: GarmentTaxonomy = {
  version: { id: 1, number: 1, published_at: null },
  categories: [
    { id: 1, code: 'tops', label: '上衣', subcategories: [{ id: 11, code: 'shirt', label: '衬衫' }] },
    { id: 2, code: 'dress', label: '连衣裙', subcategories: [] },
  ],
  colors: [{ id: 2, code: 'black', label: '黑色' }],
  patterns: [{ id: 6, code: 'striped', label: '条纹' }],
  seasons: [{ id: 3, code: 'spring', label: '春季' }, { id: 4, code: 'summer', label: '夏季' }],
  occasions: [{ id: 5, code: 'daily', label: '日常' }],
}

describe('garment form', () => {
  it('requires a valid category and converts optional values and taxonomy ids', () => {
    const form = garmentForm()
    expect(() => formAttributes(form, null, taxonomy)).toThrow('请选择分类')
    Object.assign(form, { category_id: 1, subcategory_id: 11, color_id: 2, season_ids: [3, 4], occasion_ids: [5], notes: ' 备注 ' })
    expect(formAttributes(form, null, taxonomy)).toEqual({
      image_ref: null,
      category_id: 1,
      subcategory_id: 11,
      color_id: 2,
      secondary_color_id: null,
      pattern_id: null,
      gender: null,
      top_role: null,
      season_ids: [3, 4],
      occasion_ids: [5],
      notes: '备注',
    })
  })

  it('rejects disabled options and invalid parent or role combinations', () => {
    const form = garmentForm()
    form.category_id = 9
    expect(() => formAttributes(form, null, taxonomy)).toThrow('所选分类已停用')
    form.category_id = 1
    form.subcategory_id = 99
    expect(() => formAttributes(form, null, taxonomy)).toThrow('二级分类不属于当前分类')
    form.subcategory_id = null
    form.season_ids = [99]
    expect(() => formAttributes(form, null, taxonomy)).toThrow('季节')
    form.season_ids = []
    form.category_id = 2
    form.top_role = 'inner'
    expect(() => formAttributes(form, null, taxonomy)).toThrow('上身穿着角色')
    expect(() => formAttributes({ ...form, category_id: 1, top_role: 'base' }, null, taxonomy)).not.toThrow()
  })

  it('only patches changed fields, includes category for subcategory validation and permits removing an image', () => {
    const form = garmentForm()
    form.category_id = 1
    const original = formAttributes(form, 'uploads/a.png', taxonomy)
    form.subcategory_id = 11
    expect(changedAttributes(formAttributes(form, null, taxonomy), original)).toEqual({ category_id: 1, subcategory_id: 11, image_ref: null })
    expect(changedAttributes(original, original)).toEqual({})
  })
})
