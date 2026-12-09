import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface StoreBranch {
  id: string
  name: string
}

const branches: StoreBranch[] = [
  { id: 'huaihai', name: '栖木 · 淮海店' },
  { id: 'jingan', name: '栖木 · 静安店' },
]

export const useBranchStore = defineStore('branch', () => {
  const currentBranch = ref<StoreBranch>(branches[0])

  function setCurrentBranch(id: string) {
    const branch = branches.find(item => item.id === id)
    if (!branch) {
      throw new RangeError(`Unknown store branch: ${id}`)
    }

    currentBranch.value = branch
  }

  return {
    branches,
    currentBranch,
    setCurrentBranch,
  }
})
