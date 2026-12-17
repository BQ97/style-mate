import { describe, expect, it } from 'vitest'
import { isPublicImagePath, parseCustomerImageUpload, publicImageUrl } from './customer-image'

const image = { url: '20261213/abc.png', mimeType: 'image/png', size: 12, lastModified: 1, visibility: 'public' }
const response = (data: unknown = image, ret = 200) => JSON.stringify({ ret, data })

describe('public image boundary', () => {
  it('constructs URLs for safe disk-relative paths and explicit HTTP(S) bases', () => {
    expect(publicImageUrl('https://cdn.example.com/storage/', image.url)).toBe('https://cdn.example.com/storage/20261213/abc.png')
    expect(publicImageUrl('http://style-mate.test/storage/', image.url)).toBe('http://style-mate.test/storage/20261213/abc.png')
    for (const path of ['', '/a.png', '//evil/a', 'https://evil/a', '../x', 'a/../x', 'a/%2e%2e/x', 'a\\b', 'a//b', 'a?x', 'a#x', 'a/\0b'])
      expect(isPublicImagePath(path), path).toBe(false)
    for (const base of ['', 'ftp://example.com/storage', 'https://evil.com@host/storage', 'http://host/storage?x', 'https://host/storage/../x', 'http://host:0/storage', 'http://host:65536/storage'])
      expect(() => publicImageUrl(base, image.url), base).toThrow()
  })

  it('accepts only successful, complete and safe server envelopes', () => {
    expect(parseCustomerImageUpload(200, response())).toEqual(image)
    expect(parseCustomerImageUpload(200, response({ ...image, extra: 'discarded' }))).toEqual(image)
    for (const [status, body] of [
      [500, response()],
      [200, response(image, 422)],
      [200, '{'],
      [200, response({ ...image, url: '//evil/a' })],
      [200, response({ ...image, size: 0 })],
      [200, response({ ...image, size: '12' })],
      [200, response({ ...image, size: 10 * 1024 * 1024 + 1 })],
      [200, response({ ...image, visibility: 'private' })],
      [200, response({ ...image, mimeType: null })],
      [200, response({ ...image, mimeType: ['image/png'] })],
      [Number.NaN, response()],
    ] as const)
      expect(() => parseCustomerImageUpload(status, body)).toThrow()
  })
})
