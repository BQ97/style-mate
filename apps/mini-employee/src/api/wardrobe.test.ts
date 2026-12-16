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
  parseRecognitionTask,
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
  vi.resetAllMocks()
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
      category_id: 3,
      season_id: 2,
      source: 'store_product',
    })).toEqual({
      current_page: 2,
      per_page: 20,
      category_id: 3,
      season_id: 2,
      source: 'store_product',
    })
  })

  it('omits empty optional filters instead of sending empty query values', () => {
    expect(toWardrobeQuery({
      current_page: 1,
      per_page: 20,
      color_id: 0,
      occasion_id: 0,
    })).toEqual({ current_page: 1, per_page: 20 })
  })

  it('uses the verified employee routes and HTTP verbs for wardrobe and recognition operations', async () => {
    const item = {
      category_id: 7,
      source: 'manual' as const,
      color_id: 3,
    }

    httpMocks.httpGet.mockResolvedValueOnce({ current_page: 1, last_page: 1, per_page: 20, total: 0, data: [] })
      .mockResolvedValueOnce({ garment: { id: 12 } })
      .mockResolvedValueOnce({
        task_id: 17,
        status: 'pending',
        is_simulated: false,
        result: null,
        error_code: null,
        error_message: null,
      })
    httpMocks.httpPost.mockResolvedValueOnce({ garment: { id: 12 } })
      .mockResolvedValueOnce({ task_id: 17, status: 'pending', is_simulated: false })
    await getWardrobeItems({ current_page: 1, per_page: 20 })
    await getWardrobeItem(12)
    await createWardrobeItem(item)
    await updateWardrobeItem(12, { color_id: 4 })
    await deleteWardrobeItem(12)
    await createRecognitionTask('private/garment.png')
    await getRecognitionTask(17)

    expect(httpMocks.httpGet).toHaveBeenNthCalledWith(1, '/employee/wardrobe/items', { current_page: 1, per_page: 20 })
    expect(httpMocks.httpGet).toHaveBeenNthCalledWith(2, '/employee/wardrobe/items/12')
    expect(httpMocks.httpPost).toHaveBeenNthCalledWith(1, '/employee/wardrobe/items', item)
    expect(httpMocks.http).toHaveBeenCalledWith({
      url: '/employee/wardrobe/items/12',
      method: 'PATCH',
      data: { color_id: 4 },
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

describe('recognition task responses', () => {
  const succeededTask = {
    task_id: 17,
    status: 'succeeded',
    is_simulated: false,
    result: {
      attributes: {
        category: 'tops',
        category_id: 1,
        category_label: '上衣',
        subcategory: 'shirt',
        subcategory_id: 11,
        subcategory_label: '衬衫',
        color: 'blue',
        color_id: 5,
        color_label: '蓝色',
        secondary_color: null,
        secondary_color_id: null,
        secondary_color_label: null,
        pattern: 'plain',
        pattern_id: 21,
        pattern_label: '纯色',
        gender: null,
        top_role: null,
        seasons: ['spring'],
        season_ids: [31],
        season_labels: ['春季'],
        occasions: ['daily'],
        occasion_ids: [41],
        occasion_labels: ['日常'],
        brand: null,
        size: null,
        price: null,
      },
      confidence: { category: 0.95, gender: 0.8, top_role: 0.8 },
      needs_review: false,
    },
    error_code: null,
    error_message: null,
  }

  it('parses only real, well-formed recognition task responses', () => {
    expect(parseRecognitionTask(succeededTask)).toEqual(succeededTask)
    expect(() => parseRecognitionTask({ ...succeededTask, is_simulated: true })).toThrow('识别任务响应格式无效')
    expect(() => parseRecognitionTask({ ...succeededTask, task_id: 18 })).not.toThrow()
    expect(() => parseRecognitionTask({ ...succeededTask, status: 'unknown' })).toThrow('识别任务响应格式无效')
  })

  it('rejects mismatched, simulated and malformed task lookups', async () => {
    httpMocks.httpGet.mockResolvedValueOnce({ ...succeededTask, is_simulated: true })
    await expect(getRecognitionTask(17)).rejects.toThrow('识别任务响应格式无效')

    httpMocks.httpGet.mockResolvedValueOnce({ ...succeededTask, task_id: 18 })
    await expect(getRecognitionTask(17)).rejects.toThrow('识别任务编号不匹配')

    httpMocks.httpPost.mockResolvedValueOnce({ task_id: 17, status: 'pending', is_simulated: true })
    await expect(createRecognitionTask('private/garment.png')).rejects.toThrow('识别任务创建响应格式无效')
  })
})
