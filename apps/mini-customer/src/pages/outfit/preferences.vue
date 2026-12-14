<script setup lang="ts">
import type { StylePreferences } from '@/api/styling'
import { getPreferences, updatePreferences } from '@/api/styling'
import { useTokenStore } from '@/store/token'
import { outfitError } from './errors'

definePage({ style: { navigationBarTitleText: '穿搭偏好' } })

const token = useTokenStore()
const fields = [
  { key: 'occasions', label: '常用场合', placeholder: '场合代码，逗号分隔' },
  { key: 'styles', label: '风格', placeholder: '风格，逗号分隔' },
  { key: 'preferred_colors', label: '偏好颜色', placeholder: '颜色代码，逗号分隔' },
  { key: 'avoided_colors', label: '避开颜色', placeholder: '颜色代码，逗号分隔' },
  { key: 'seasons', label: '季节', placeholder: '季节代码，逗号分隔' },
  { key: 'size_preferences', label: '尺码', placeholder: '尺码，逗号分隔' },
] as const
type Field = typeof fields[number]['key']
const form = reactive<Record<Field | 'budget_max', string>>({ occasions: '', styles: '', preferred_colors: '', avoided_colors: '', seasons: '', size_preferences: '', budget_max: '' })
const loading = ref(false)
const saving = ref(false)
const loaded = ref(false)
const error = ref('')
let revision = 0

function fill(p: StylePreferences) {
  for (const { key } of fields)
    form[key] = p[key].join(', ')
  form.budget_max = p.budget_max === null ? '' : String(p.budget_max)
}
function clearForm() {
  for (const { key } of fields)
    form[key] = ''
  form.budget_max = ''
}
watch(() => token.hasLogin ? token.validToken : '', () => {
  revision++
  clearForm()
  loaded.value = false
  loading.value = false
  saving.value = false
}, { flush: 'sync' })

async function load() {
  if (!token.ensureValidSession() || loading.value)
    return
  const session = token.validToken
  const request = ++revision
  loading.value = true
  error.value = ''
  try {
    const p = await getPreferences()
    if (request === revision && token.hasLogin && token.validToken === session) {
      fill(p)
      loaded.value = true
    }
  }
  catch (e) {
    if (request === revision)
      error.value = outfitError(e, '读取失败，请重试')
  }
  finally {
    if (request === revision)
      loading.value = false
  }
}
async function save() {
  if (!loaded.value || saving.value || !token.ensureValidSession())
    return
  const list = (value: string) => value.split(/[,，]/).map(s => s.trim()).filter(Boolean)
  const budget = form.budget_max.trim()
  if (budget && (!Number.isFinite(Number(budget)) || Number(budget) < 0 || Number(budget) > 9999999999.99)) {
    error.value = '请输入有效的预算上限'
    return
  }
  const p: StylePreferences = {
    occasions: list(form.occasions),
    styles: list(form.styles),
    preferred_colors: list(form.preferred_colors),
    avoided_colors: list(form.avoided_colors),
    seasons: list(form.seasons),
    size_preferences: list(form.size_preferences),
    budget_max: budget ? Number(budget) : null,
  }
  const session = token.validToken
  const request = ++revision
  saving.value = true
  error.value = ''
  try {
    const result = await updatePreferences(p)
    if (request === revision && token.hasLogin && session === token.validToken) {
      fill(result)
      uni.showToast({ title: '偏好已保存', icon: 'success' })
    }
  }
  catch (e) {
    if (request === revision)
      error.value = outfitError(e, '保存失败，请重试')
  }
  finally {
    if (request === revision)
      saving.value = false
  }
}
onLoad(() => {
  void load()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4">
    <view class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#68756a]">均为选填；本次搭配条件不会修改长期偏好。场合、颜色和季节请填写服务端分类代码。</text>
      <text v-if="loading" class="block py-4">读取中…</text>
      <template v-if="loaded">
        <wd-input v-for="field in fields" :key="field.key" v-model="form[field.key]" :label="field.label" :placeholder="field.placeholder" clearable />
        <wd-input v-model="form.budget_max" label="预算上限" placeholder="选填，金额" clearable />
        <wd-button class="mt-4 w-full" type="primary" :disabled="saving" :loading="saving" @click="save">
          保存偏好
        </wd-button>
        <wd-button class="mt-3 w-full" variant="plain" :disabled="saving" @click="clearForm">
          清空表单（保存后生效）
        </wd-button>
      </template>
      <text v-if="error" class="mt-3 block text-[24rpx] text-[#b54747]">{{ error }}</text>
      <wd-button v-if="!loaded && !loading" class="mt-3" @click="load">
        重试
      </wd-button>
    </view>
  </view>
</template>
