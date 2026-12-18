import { beforeEach, describe, expect, it, vi } from 'vitest'
import { updateOutfitDraft } from './outfit'

const http = vi.hoisted(() => vi.fn())
vi.mock('@/http/http', () => ({ http, httpGet: vi.fn(), httpPost: vi.fn() }))

beforeEach(() => vi.clearAllMocks())

describe('employee outfit draft update API', () => {
  it('patches draft conditions and ordered garment IDs through the documented endpoint', () => {
    const input = {
      plan_gender: 'female' as const,
      conditions: { source: 'mixed', occasion_id: 2 },
      items: [{ garment_id: 14, position: 0 }, { garment_id: 18, position: 1 }],
    }

    updateOutfitDraft(71, input)

    expect(http).toHaveBeenCalledWith({
      url: '/employee/outfits/71',
      method: 'PATCH',
      data: input,
    })
  })
})
