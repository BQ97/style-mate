import type { OutfitDraft } from './draft'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'
import { planInput, resolvePlanItems } from './plan'

vi.mock('@/api/styling', () => ({ getProducts: vi.fn() }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeGarment: vi.fn() }))
const draft: OutfitDraft = { occasionId: 5, planGender: 'male', source: 'mixed', style: '', seasonIds: [], budget: '', excludedColorIds: [], selected: [] }
const plan = [{ garment_id: 1, position: 1, reason: 'a' }, { garment_id: 2, position: 2, reason: 'b' }]
const personalGarment = { id: 1, category_id: 1, category_label: '上衣', color_id: 2, color_label: '蓝色', image_ref: null, gender: 'male' } as Awaited<ReturnType<typeof getWardrobeGarment>>
const productItem = { id: 2, category_id: 2, category_label: '裤装', color_id: null, color_label: null, image_ref: null, gender: 'unisex' } as Awaited<ReturnType<typeof getProducts>>['data'][number]
beforeEach(() => vi.resetAllMocks())
describe('outfit plan candidates', () => {
  it('omits empty optional conditions and maps selected pieces', () => {
    expect(planInput(draft)).toEqual({ source: 'mixed', occasion_id: 5, plan_gender: 'male' })
    expect(planInput({ ...draft, selected: [{ id: 3, kind: 'personal', category_id: 1, category_label: '上衣', color_id: null, color_label: null, image_ref: null, gender: 'unisex' }], seasonIds: [7, 8], excludedColorIds: [9] })).toEqual({ source: 'mixed', occasion_id: 5, plan_gender: 'male', season_ids: [7, 8], excluded_color_ids: [9], garment_ids: [3] })
    expect(() => planInput({ ...draft, planGender: '' })).toThrow('男装或女装')
    expect(() => planInput({ ...draft, occasionId: null })).toThrow('请选择本次场合')
  })
  it('resolves personal and authorized paginated store candidates in plan order', async () => {
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce(personalGarment).mockRejectedValueOnce({ code: 404 })
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [], lastPage: 2 }).mockResolvedValueOnce({ data: [productItem], lastPage: 2 })
    expect((await resolvePlanItems(plan)).map(p => [p.id, p.kind, p.gender, p.category_label, p.color_label])).toEqual([[1, 'personal', 'male', '上衣', '蓝色'], [2, 'product', 'unisex', '裤装', null]])
  })
  it('rejects revoked or unreachable candidates without fabricating items', async () => {
    vi.mocked(getWardrobeGarment).mockRejectedValue({ code: 404 })
    vi.mocked(getProducts).mockResolvedValue({ data: [], lastPage: 1 })
    await expect(resolvePlanItems(plan)).rejects.toThrow('失效')
    vi.mocked(getWardrobeGarment).mockRejectedValue(new Error('offline'))
    await expect(resolvePlanItems(plan)).rejects.toThrow('offline')
  })
})
