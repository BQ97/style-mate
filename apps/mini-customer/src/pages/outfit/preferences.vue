<script setup lang="ts">
import type { PreferencesInput, StylePreferences } from '@/api/styling'
import { getPreferences, updatePreferences } from '@/api/styling'
import { useTaxonomy } from '@/hooks/useTaxonomy'
import { useTokenStore } from '@/store/token'
import TaxonomyMultiSelect from '@/components/taxonomy-select/TaxonomyMultiSelect.vue'
import { outfitError } from './errors'
import { outfitStyleOptions } from './style-options'

definePage({ style: { navigationBarTitleText: '穿搭偏好' } })

const token = useTokenStore()
const session = () => token.hasLogin ? token.validToken : ''
const taxonomy = useTaxonomy(session)
const taxonomyState = taxonomy.state
const form = reactive({
  occasion_ids: [] as number[],
  styles: [] as string[],
  preferred_color_ids: [] as number[],
  avoided_color_ids: [] as number[],
  season_ids: [] as number[],
})
const loading = ref(false)
const saving = ref(false)
const loaded = ref(false)
const error = ref('')
let revision = 0

function fill(p: StylePreferences) {
  form.occasion_ids = [...p.occasion_ids]
  form.styles = [...p.styles]
  form.preferred_color_ids = [...p.preferred_color_ids]
  form.avoided_color_ids = [...p.avoided_color_ids]
  form.season_ids = [...p.season_ids]
}
function clearForm() {
  form.occasion_ids = []
  form.styles = []
  form.preferred_color_ids = []
  form.avoided_color_ids = []
  form.season_ids = []
}
watch(() => token.hasLogin ? token.validToken : '', () => {
  revision++
  clearForm()
  taxonomy.reset()
  loaded.value = false
  loading.value = false
  saving.value = false
}, { flush: 'sync' })

async function load() {
  if (!token.ensureValidSession() || loading.value)
    return
  const start = token.validToken
  const request = ++revision
  loading.value = true
  error.value = ''
  try {
    const p = await getPreferences()
    if (request === revision && token.hasLogin && token.validToken === start) {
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
  const p: PreferencesInput = {
    occasion_ids: [...form.occasion_ids],
    styles: [...form.styles],
    preferred_color_ids: [...form.preferred_color_ids],
    avoided_color_ids: [...form.avoided_color_ids],
    season_ids: [...form.season_ids],
  }
  const start = token.validToken
  const request = ++revision
  saving.value = true
  error.value = ''
  try {
    const result = await updatePreferences(p)
    if (request === revision && token.hasLogin && start === token.validToken) {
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
function toggleStyle(value: string) {
  const index = form.styles.indexOf(value)
  if (index === -1)
    form.styles.push(value)
  else
    form.styles.splice(index, 1)
}
onLoad(() => {
  void taxonomy.load(true)
  void load()
})
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] p-4">
    <view class="rounded-[18rpx] bg-white p-4">
      <text class="block text-[24rpx] text-[#68756a]">均为选填；本次搭配条件不会修改长期偏好。场合、颜色和季节请从当前发布规则选择。</text>
      <text v-if="taxonomyState.loading" class="mt-2 block text-[22rpx] text-[#899189]">分类规则加载中…</text>
      <view v-else-if="taxonomyState.error" class="mt-2 flex items-center gap-2">
        <text class="text-[22rpx] text-[#b54747]">{{ taxonomyState.error }}</text>
        <wd-button size="small" plain @click="taxonomy.load(true)">
          重试
        </wd-button>
      </view>
      <text v-if="loading" class="block py-4">读取中…</text>
      <template v-if="loaded">
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">常用场合</text>
          <TaxonomyMultiSelect v-model="form.occasion_ids" :options="taxonomyState.data?.occasions ?? []" :disabled="saving" show-empty empty-label="不限" />
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">风格</text>
          <view class="flex flex-wrap gap-1">
            <wd-button
              size="small"
              :disabled="saving"
              :type="form.styles.length === 0 ? 'primary' : 'default'"
              :variant="form.styles.length === 0 ? 'base' : 'plain'"
              @click="form.styles = []"
            >
              不限
            </wd-button>
            <wd-button
              v-for="option in outfitStyleOptions"
              :key="option.value"
              size="small"
              :disabled="saving"
              :type="form.styles.includes(option.value) ? 'primary' : 'default'"
              :variant="form.styles.includes(option.value) ? 'base' : 'plain'"
              @click="toggleStyle(option.value)"
            >
              {{ option.label }}
            </wd-button>
          </view>
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">偏好颜色</text>
          <TaxonomyMultiSelect v-model="form.preferred_color_ids" :options="taxonomyState.data?.colors ?? []" :disabled="saving" show-empty empty-label="不限" />
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">避开颜色</text>
          <TaxonomyMultiSelect v-model="form.avoided_color_ids" :options="taxonomyState.data?.colors ?? []" :disabled="saving" show-empty empty-label="不限" />
        </view>
        <view class="mt-3">
          <text class="mb-1 block text-[25rpx]">季节</text>
          <TaxonomyMultiSelect v-model="form.season_ids" :options="taxonomyState.data?.seasons ?? []" :disabled="saving" show-empty empty-label="不限" />
        </view>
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
