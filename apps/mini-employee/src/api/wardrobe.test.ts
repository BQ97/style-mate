import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  clearRecognitionImagesExcept,
  createRecognitionRecoveryRecord,
  createRecognitionTask,
  createWardrobeItem,
  deleteWardrobeItem,
  forgetRecognitionImage,
  getRecognitionTask,
  getRememberedRecognitionImage,
  getWardrobeItem,
  getWardrobeItems,
  hasRequiredGarmentImage,
  isRecognitionRecoveryRecord,
  matchesRecognitionRecoveryScope,
  rememberRecognitionImage,
  toWardrobeQuery,
  updateWardrobeItem,
} from './wardrobe'

const httpMocks = vi.hoisted(() => ({
  http: vi.fn(),
  httpDelete: vi.fn(),
  httpGet: vi.fn(),
  httpPost: vi.fn(),
}))

vi.mock('@/http/http', () => httpMocks)

beforeEach(() => {
  vi.clearAllMocks()
  clearRecognitionImagesExcept(null)
})

describe('hasRequiredGarmentImage', () => {
  it('requires a server image reference or a selected local image', () => {
    expect(hasRequiredGarmentImage(null, '')).toBe(false)
    expect(hasRequiredGarmentImage('   ', '')).toBe(false)
    expect(hasRequiredGarmentImage(null, '/tmp/garment.png')).toBe(true)
    expect(hasRequiredGarmentImage('private/garment.png', '')).toBe(true)
  })
})

describe('toWardrobeQuery', () => {
  it('only sends supported, selected server filters alongside pagination', () => {
    expect(toWardrobeQuery({
      current_page: 2,
      per_page: 20,
      category: 'tops',
      season: 'winter',
      source: 'store_product',
    })).toEqual({
      current_page: 2,
      per_page: 20,
      category: 'tops',
      season: 'winter',
      source: 'store_product',
    })
  })

  it('omits empty optional filters instead of sending empty query values', () => {
    expect(toWardrobeQuery({
      current_page: 1,
      per_page: 20,
      color: '',
      occasion: '',
    })).toEqual({ current_page: 1, per_page: 20 })
  })

  it('uses the verified employee routes and HTTP verbs for wardrobe and recognition operations', () => {
    const item = {
      category: 'tops',
      source: 'manual' as const,
      color: 'blue',
    }

    getWardrobeItems({ current_page: 1, per_page: 20 })
    getWardrobeItem(12)
    createWardrobeItem(item)
    updateWardrobeItem(12, { color: 'red' })
    deleteWardrobeItem(12)
    createRecognitionTask('private/garment.png')
    getRecognitionTask(17)

    expect(httpMocks.httpGet).toHaveBeenNthCalledWith(1, '/employee/wardrobe/items', { current_page: 1, per_page: 20 })
    expect(httpMocks.httpGet).toHaveBeenNthCalledWith(2, '/employee/wardrobe/items/12')
    expect(httpMocks.httpPost).toHaveBeenNthCalledWith(1, '/employee/wardrobe/items', item)
    expect(httpMocks.http).toHaveBeenCalledWith({
      url: '/employee/wardrobe/items/12',
      method: 'PATCH',
      data: { color: 'red' },
    })
    expect(httpMocks.httpDelete).toHaveBeenCalledWith('/employee/wardrobe/items/12')
    expect(httpMocks.httpPost).toHaveBeenNthCalledWith(2, '/employee/wardrobe/recognition-tasks', { image_ref: 'private/garment.png' })
    expect(httpMocks.httpGet).toHaveBeenNthCalledWith(3, '/employee/ai-tasks/17')
  })

  it('scopes in-memory image references to both employee and branch and purges them on session changes', () => {
    const firstScope = { employeeId: 7, branchId: '10' }
    const otherEmployee = { employeeId: 8, branchId: '10' }
    const otherBranch = { employeeId: 7, branchId: '11' }

    rememberRecognitionImage(22, 'private/image-ref', firstScope)

    expect(getRememberedRecognitionImage(22, firstScope)).toBe('private/image-ref')
    expect(getRememberedRecognitionImage(22, otherEmployee)).toBeUndefined()
    expect(getRememberedRecognitionImage(22, otherBranch)).toBeUndefined()

    clearRecognitionImagesExcept(otherBranch)
    expect(getRememberedRecognitionImage(22, firstScope)).toBeUndefined()
  })

  it('binds persisted task recovery to employee and branch, rejecting legacy branch-only keys', () => {
    const scope = { employeeId: 7, branchId: '10' }
    const record = createRecognitionRecoveryRecord(22, scope)

    expect(record).toEqual({ taskId: 22, employeeId: 7, branchId: '10' })
    expect(isRecognitionRecoveryRecord(record)).toBe(true)
    if (!record)
      throw new Error('Expected a valid recognition recovery record')
    expect(matchesRecognitionRecoveryScope(record, scope)).toBe(true)
    expect(matchesRecognitionRecoveryScope(record, { employeeId: 8, branchId: '10' })).toBe(false)
    expect(matchesRecognitionRecoveryScope(record, { employeeId: 7, branchId: '11' })).toBe(false)
    expect(isRecognitionRecoveryRecord({ taskId: 22, branchId: '10' })).toBe(false)
    expect(createRecognitionRecoveryRecord(0, scope)).toBeNull()
  })

  it('forgets only the reference for the requested account and branch', () => {
    const firstScope = { employeeId: 7, branchId: '10' }
    const secondScope = { employeeId: 8, branchId: '10' }
    rememberRecognitionImage(22, 'first-private-ref', firstScope)
    rememberRecognitionImage(22, 'second-private-ref', secondScope)

    forgetRecognitionImage(22, firstScope)

    expect(getRememberedRecognitionImage(22, firstScope)).toBeUndefined()
    expect(getRememberedRecognitionImage(22, secondScope)).toBe('second-private-ref')
  })

  it('clears every in-memory private reference when the employee session ends', () => {
    const firstScope = { employeeId: 7, branchId: '10' }
    const secondScope = { employeeId: 8, branchId: '20' }
    rememberRecognitionImage(22, 'first-private-ref', firstScope)
    rememberRecognitionImage(22, 'second-private-ref', secondScope)

    clearRecognitionImagesExcept(null)

    expect(getRememberedRecognitionImage(22, firstScope)).toBeUndefined()
    expect(getRememberedRecognitionImage(22, secondScope)).toBeUndefined()
  })
})
