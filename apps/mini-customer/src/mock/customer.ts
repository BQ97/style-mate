export interface Garment {
  id: number
  name: string
  category: string
  color: string
  season: string
  tone: 'linen' | 'slate' | 'olive' | 'brown'
  shape: 'top' | 'trouser' | 'skirt'
}

export const sampleGarments: Garment[] = [
  { id: 1, name: '米白色亚麻衬衫', category: '上装', color: '米白', season: '春夏', tone: 'linen', shape: 'top' },
  { id: 2, name: '炭灰直筒长裤', category: '下装', color: '炭灰', season: '四季', tone: 'slate', shape: 'trouser' },
  { id: 3, name: '苔绿针织开衫', category: '外套', color: '苔绿', season: '春秋', tone: 'olive', shape: 'top' },
  { id: 4, name: '深棕垂感半身裙', category: '半身裙', color: '深棕', season: '秋冬', tone: 'brown', shape: 'skirt' },
]

export const recentPieces = sampleGarments.slice(0, 2)

export const sampleLooks = [
  { id: 1, title: '轻松利落的通勤日', scene: '通勤', pieces: 2, source: '我的搭配' },
  { id: 2, title: '周末的温柔层次', scene: '周末', pieces: 3, source: '门店推荐' },
]
