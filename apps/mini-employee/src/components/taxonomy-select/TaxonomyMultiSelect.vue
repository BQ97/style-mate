<script setup lang="ts">
import type { TaxonomyOption } from '@/api/taxonomy'

const props = withDefaults(defineProps<{
  modelValue: number[]
  options: TaxonomyOption[]
  disabled?: boolean
  showEmpty?: boolean
  emptyLabel?: string
}>(), {
  disabled: false,
  showEmpty: false,
  emptyLabel: '不限',
})

const emit = defineEmits<{
  'update:modelValue': [value: number[]]
}>()

function choose(value: number | null) {
  if (props.disabled)
    return
  if (value === null) {
    emit('update:modelValue', [])
    return
  }
  if (props.modelValue.includes(value))
    emit('update:modelValue', props.modelValue.filter(id => id !== value))
  else
    emit('update:modelValue', [...props.modelValue, value])
}
</script>

<template>
  <view class="w-full flex flex-wrap justify-start gap-1">
    <wd-button
      v-if="showEmpty"
      size="small"
      :disabled="disabled"
      :type="modelValue.length === 0 ? 'primary' : 'default'"
      :variant="modelValue.length === 0 ? 'base' : 'plain'"
      @click="choose(null)"
    >
      {{ emptyLabel }}
    </wd-button>
    <wd-button
      v-for="option in options"
      :key="option.id"
      size="small"
      :disabled="disabled"
      :type="modelValue.includes(option.id) ? 'primary' : 'default'"
      :variant="modelValue.includes(option.id) ? 'base' : 'plain'"
      @click="choose(option.id)"
    >
      {{ option.label }}
    </wd-button>
    <text v-if="!options.length" class="text-[22rpx] text-[#899189]">暂无可选项</text>
  </view>
</template>
