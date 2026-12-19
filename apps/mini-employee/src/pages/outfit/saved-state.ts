import type { OutfitSessionScope } from './session'
import { readMannequinTaskRecovery } from './session'

export function readTask(scope: OutfitSessionScope | null, outfitId: number) {
  return scope ? readMannequinTaskRecovery(scope, outfitId) : 0
}
