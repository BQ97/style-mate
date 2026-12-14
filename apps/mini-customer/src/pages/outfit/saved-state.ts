import type { SavedDetail } from '@/api/saved-outfits'

export function outfitSource(detail: SavedDetail) {
  const source = detail.outfit.conditions?.source
  if (source === 'personal_wardrobe')
    return '个人衣橱'
  if (source === 'store_products')
    return '门店商品'
  if (source === 'mixed')
    return '个人衣橱和门店商品'
  const sources = detail.items.map(item => item.item_snapshot.source)
  if (sources.length && sources.every(item => item === 'store_product'))
    return '门店商品'
  if (sources.includes('store_product') && sources.some(item => item === 'manual' || item === 'recognition'))
    return '个人衣橱和门店商品'
  if (sources.length && sources.every(item => item === 'manual' || item === 'recognition'))
    return '个人衣橱'
  return detail.outfit.service_id ? '门店服务' : '个人方案'
}
export function snapshotReason(detail: SavedDetail, id: number) {
  const reasons = detail.outfit.conditions?.generated_reasons
  if (!Array.isArray(reasons))
    return ''
  return reasons.find(item => item && item.garment_id === id && typeof item.reason === 'string')?.reason || ''
}
export function taskKey(owner: number, outfit: number) {
  return `saved-outfit-render:${owner}:${outfit}`
}
export function readTask(owner: number, outfit: number) {
  const value = uni.getStorageSync(taskKey(owner, outfit))
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0 ? value : 0
}
