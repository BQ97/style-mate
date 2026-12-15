import { describe, expect, it } from 'vitest'
import { changedAttributes, formAttributes, garmentForm } from './garment-form'

describe('garment form', () => {
  it('requires a category and converts optional values and multi-value codes', () => {
    const form = garmentForm()
    expect(() => formAttributes(form, null)).toThrow('分类')
    Object.assign(form, { category: ' tops ', seasons: 'spring， summer, ', occasions: 'daily', notes: ' 备注 ' })
    expect(formAttributes(form, null)).toEqual({
      image_ref: null,
      category: 'tops',
      subcategory: null,
      color: null,
      secondary_color: null,
      pattern: null,
      gender: null,
      top_role: null,
      seasons: ['spring', 'summer'],
      occasions: ['daily'],
      notes: '备注',
    })
    form.seasons = 'x'.repeat(51)
    expect(() => formAttributes(form, null)).toThrow('季节')
  })

  it('only patches changed fields, includes category for subcategory validation and permits removing an image', () => {
    const form = garmentForm()
    form.category = 'tops'
    const original = formAttributes(form, 'uploads/a.png')
    form.subcategory = 'shirt'
    expect(changedAttributes(formAttributes(form, null), original)).toEqual({ category: 'tops', subcategory: 'shirt', image_ref: null })
    expect(changedAttributes(original, original)).toEqual({})
  })
})
