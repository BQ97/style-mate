import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getProducts } from '@/api/styling'
import { getWardrobeGarment } from '@/api/wardrobe'
import { planInput, resolvePlanItems } from './plan'

vi.mock('@/api/styling', () => ({ getProducts: vi.fn() }))
vi.mock('@/api/wardrobe', () => ({ getWardrobeGarment: vi.fn() }))
const draft = { occasion: ' work ', planGender: 'male' as const, source: 'mixed' as const, style: '', seasons: '', budget: '', excludedColors: '', selected: [] }
const plan = [{ garment_id: 1, position: 1, reason: 'a' }, { garment_id: 2, position: 2, reason: 'b' }]
beforeEach(() => vi.resetAllMocks())
describe('outfit plan candidates', () => {
  it('omits empty optional conditions and maps selected pieces', () => {
    expect(planInput(draft)).toEqual({ source: 'mixed', occasion: 'work', plan_gender: 'male' })
    expect(planInput({ ...draft, selected: [{ id: 3, kind: 'personal', category: 'tops', color: null, image_ref: null, gender: 'unisex' }], seasons: 'spring，summer' })).toEqual({ source: 'mixed', occasion: 'work', plan_gender: 'male', seasons: ['spring', 'summer'], garment_ids: [3] })
    expect(() => planInput({ ...draft, planGender: '' })).toThrow('男装或女装')
  })
  it('resolves personal and authorized paginated store candidates in plan order', async () => {
    vi.mocked(getWardrobeGarment).mockResolvedValueOnce({ id: 1, category: 'tops', color: 'blue', image_ref: null, gender: 'male' } as Awaited<ReturnType<typeof getWardrobeGarment>>).mockRejectedValueOnce({ code: 404 })
    vi.mocked(getProducts).mockResolvedValueOnce({ data: [], lastPage: 2 }).mockResolvedValueOnce({ data: [{ id: 2, category: 'pants', color: null, image_ref: null, gender: 'unisex' } as Awaited<ReturnType<typeof getProducts>>['data'][number]], lastPage: 2 })
    expect((await resolvePlanItems(plan)).map(p => [p.id, p.kind, p.gender])).toEqual([[1, 'personal', 'male'], [2, 'product', 'unisex']])
  })
  it('rejects revoked or unreachable candidates without fabricating items', async () => {
    vi.mocked(getWardrobeGarment).mockRejectedValue({ code: 404 })
    vi.mocked(getProducts).mockResolvedValue({ data: [], lastPage: 1 })
    await expect(resolvePlanItems(plan)).rejects.toThrow('失效')
    vi.mocked(getWardrobeGarment).mockRejectedValue(new Error('offline'))
    await expect(resolvePlanItems(plan)).rejects.toThrow('offline')
  })
})
