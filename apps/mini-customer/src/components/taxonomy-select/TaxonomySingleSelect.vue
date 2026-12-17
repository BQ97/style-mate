<script setup lang="ts">
import type { TaxonomyOption } from '@/api/taxonomy'

const props = withDefaults(defineProps<{
  modelValue: number | null
  options: TaxonomyOption[]
  disabled?: boolean
  showEmpty?: boolean
  emptyLabel?: string
  clearable?: boolean
}>(), {
  disabled: false,
  showEmpty: false,
  emptyLabel: '未设置',
  clearable: true,
})

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
}>()

function choose(value: number | null) {
  if (props.disabled)
    return
  if (value === null) {
    if (props.clearable)
      emit('update:modelValue', null)
    return
  }
  if (value === props.modelValue) {
    if (props.clearable)
      emit('update:modelValue', null)
    return
  }
  emit('update:modelValue', value)
}
</script>

<template>
  <view class="w-full flex flex-wrap justify-start gap-1">
    <wd-button
      v-if="showEmpty"
      size="small"
      :disabled="disabled"
      :type="modelValue === null ? 'primary' : 'default'"
      :variant="modelValue === null ? 'base' : 'plain'"
      @click="choose(null)"
    >
      {{ emptyLabel }}
    </wd-button>
    <wd-button
      v-for="option in options"
      :key="option.id"
      size="small"
      :disabled="disabled"
      :type="modelValue === option.id ? 'primary' : 'default'"
      :variant="modelValue === option.id ? 'base' : 'plain'"
      @click="choose(option.id)"
    >
      {{ option.label }}
    </wd-button>
    <text v-if="!options.length" class="text-[22rpx] text-[#899189]">暂无可选项</text>
  </view>
</template>
