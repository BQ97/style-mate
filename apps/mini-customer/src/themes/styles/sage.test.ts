import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const source = readFileSync('src/themes/styles/sage.scss', 'utf8')
const declarations = new Map<string, string>()

for (const line of source.split(/\r?\n/)) {
  const separator = line.indexOf(':')
  const name = line.slice(0, separator).trim()

  if (separator > -1 && name.startsWith('--')) {
    declarations.set(name, line.slice(separator + 1).replace(/;$/, '').trim())
  }
}
const semanticTokens = [
  ...Array.from({ length: 10 }, (_, index) => `primary-${index + 1}`),
  ...['danger', 'success', 'warning'].flatMap(name =>
    ['main', 'hover', 'clicked', 'disabled', 'particular', 'surface'].map(token => `${name}-${token}`),
  ),
  ...['text', 'icon'].flatMap(name =>
    ['main', 'secondary', 'auxiliary', 'disabled', 'placeholder', 'white'].map(token => `${name}-${token}`),
  ),
  ...['border-extra-strong', 'border-strong', 'border-main', 'border-light', 'border-white', 'border-zero'],
  ...['filled-extra-strong', 'filled-strong', 'filled-content', 'filled-bottom', 'filled-oppo', 'filled-zero'],
  ...['divider-main', 'divider-light', 'divider-strong', 'divider-white'],
  ...['feedback-hover', 'feedback-active', 'feedback-accent'],
  ...['opacfilled-tooltip-toast-cover', 'opacfilled-main-cover', 'opacfilled-light-cover'],
  ...['picker-view-mask-start-color', 'picker-view-mask-end-color'],
  ...['yellow', 'cyan', 'purple', 'grape', 'pink'].flatMap(color =>
    ['background', 'border', 'content'].map(token => `classifyapplication-${color}-${token}`),
  ),
]

describe('sage shared theme', () => {
  it('mounts the Wot tokens on pages, themed roots, and portal overlays', () => {
    expect(source).toContain('page,\n.wot-theme-sage,\n.wot-theme-sage .wd-root-portal')
    expect(source).toContain('@include sage-theme-vars();')
  })

  it('provides concrete values for every Wot semantic token family', () => {
    for (const token of semanticTokens) {
      const name = `--wot-${token}`
      const value = declarations.get(name)

      expect(value, `${name} should be defined`).toBeDefined()
      expect(value).toMatch(/^(#[\da-f]{6}(?:[\da-f]{2})?|transparent)$/i)
    }
  })

  it('keeps Wot and shared button colors aligned to the existing sage green', () => {
    expect(declarations.get('--wot-primary-6')).toBe('#435b49ff')
    expect(declarations.get('--wot-button-primary-bg')).toBe('#435b49')
    expect(declarations.get('--wot-button-primary-bg-active')).toBe('#354a38')
    expect(declarations.get('--style-mate-primary')).toBe('#435b49')
  })
})
