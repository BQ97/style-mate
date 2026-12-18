import { afterEach, describe, expect, it, vi } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { getEnvBaseUrl } from './index'

vi.mock('@uni-helper/uni-env', () => ({ isMpWeixin: false }))

afterEach(() => vi.unstubAllEnvs())

describe('employee API base URL', () => {
  it('removes trailing slashes so employee paths join the /api root cleanly', () => {
    vi.stubEnv('VITE_SERVER_BASEURL', 'https://api.example.com/api///')
    expect(getEnvBaseUrl()).toBe('https://api.example.com/api')
  })

  it('documents /api roots and all WeChat environment overrides in the checked-in example', () => {
    const example = readFileSync(resolve(process.cwd(), 'env/.env.example'), 'utf8')
    expect(example).toContain('VITE_SERVER_BASEURL=https://your-api.example/api')
    expect(example).toContain('VITE_SERVER_BASEURL__WEIXIN_DEVELOP=')
    expect(example).toContain('VITE_SERVER_BASEURL__WEIXIN_TRIAL=')
    expect(example).toContain('VITE_SERVER_BASEURL__WEIXIN_RELEASE=')
  })
})
