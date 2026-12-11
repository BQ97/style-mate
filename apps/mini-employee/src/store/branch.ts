import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface StoreBranch {
  id: string
  name: string
  role?: 'employee' | 'store_manager'
}

export const useBranchStore = defineStore('branch', () => {
  const currentBranch = ref<StoreBranch | null>(null)

  function setCurrentBranch(branch: StoreBranch | null) {
    currentBranch.value = branch
  }

  function clearBranch() {
    currentBranch.value = null
    uni.removeStorageSync('branch')
  }

  return { currentBranch, setCurrentBranch, clearBranch }
})
