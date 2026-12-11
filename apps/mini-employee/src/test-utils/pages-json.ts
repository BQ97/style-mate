import { initPreContext, parseJson } from '@dcloudio/uni-cli-shared'

export function parseH5PagesJson(code: string) {
  initPreContext('h5')
  return parseJson(code, true, 'pages.json')
}
