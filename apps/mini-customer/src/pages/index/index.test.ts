import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { compileStyle, parse } from '@vue/compiler-sfc'
import { describe, expect, it } from 'vitest'
import { compileString } from 'sass'

describe('首页快捷入口布局', () => {
  it('提示占用完整文案宽度并保持单行', () => {
    const filename = resolve('src/pages/index/index.vue')
    const source = readFileSync(filename, 'utf8')
    const { descriptor } = parse(source, { filename })
    const styleSource = descriptor.styles[0]?.content ?? ''
    const css = compileString(styleSource).css
    const result = compileStyle({ source: css, filename, id: 'data-v-quick-action', scoped: true })
    expect(result.errors).toEqual([])

    const stylesheet = document.createElement('style')
    stylesheet.textContent = `${'.wd-cell__right { flex: 1; } .wd-cell__label { white-space: normal; }'} ${result.code}`
    document.head.appendChild(stylesheet)

    const action = document.createElement('div')
    action.className = 'action-list'
    action.setAttribute('data-v-quick-action', '')
    action.innerHTML = '<div class="wd-cell__right"></div><div class="wd-cell__label">预览一套造型的上身效果</div>'
    document.body.appendChild(action)

    try {
      expect(getComputedStyle(action.querySelector('.wd-cell__right')!).flexGrow).toBe('0')
      expect(getComputedStyle(action.querySelector('.wd-cell__label')!).whiteSpace).toBe('nowrap')
    }
    finally {
      action.remove()
      stylesheet.remove()
    }
  })
})
