import { describe, expect, it } from 'vitest'
import { tabBar } from './config'

describe('employee tabBar theme', () => {
  it('uses the same sage selected and muted colors as the client', () => {
    expect(tabBar).toMatchObject({
      color: '#899189',
      selectedColor: '#435b49',
      backgroundColor: '#FFFFFF',
    })
  })
})
