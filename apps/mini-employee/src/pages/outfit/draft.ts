import { effectScope, reactive, watch } from 'vue'

export type PlanGender = 'male' | 'female'
export const planGenderLabels: Record<PlanGender, string> = { male: '男装', female: '女装' }

export interface OutfitDraft {
  occasionId: number | null
  planGender: PlanGender | ''
  style: string
  seasonIds: number[]
  excludedColorIds: number[]
}

function emptyDraft(): OutfitDraft {
  return { occasionId: null, planGender: '', style: '', seasonIds: [], excludedColorIds: [] }
}

const draft = reactive<OutfitDraft>(emptyDraft())
let owner = ''
let bound = false

export function outfitDraft(session: string, getSession?: () => string) {
  if (!bound && getSession) {
    bound = true
    effectScope(true).run(() => {
      watch(getSession, value => outfitDraft(value), { flush: 'sync' })
    })
  }
  if (!session || owner !== session) {
    Object.assign(draft, emptyDraft())
    owner = session
  }
  return draft
}

export function clearOutfitDraft() {
  Object.assign(draft, emptyDraft())
}
