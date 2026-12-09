<script setup lang="ts">
import type { FormInstance, FormSchema } from '@wot-ui/ui/components/wd-form/types'

definePage({ style: { navigationBarTitleText: '添加衣物' } })

const categories = ['上装', '下装', '连衣裙', '外套', '鞋履']
const seasons = ['春夏', '秋冬', '四季']
const form = reactive({ name: '', category: '上装', color: '', season: '春夏', image: '' })
const formRef = ref<FormInstance>()
const formSchema: FormSchema = {
  validate(model) {
    return typeof model.name === 'string' && model.name.trim()
      ? []
      : [{ path: ['name'], message: '请填写衣物名称' }]
  },
  isRequired: path => path === 'name',
}
const categoryOptions = categories.map(category => ({ label: category, value: category }))
const seasonOptions = seasons.map(season => ({ label: season, value: season }))
const categoryPickerVisible = ref(false)
const seasonPickerVisible = ref(false)
const categoryPickerValue = computed({
  get: () => [form.category],
  set: (values: string[]) => {
    const value = values[0]
    if (value) {
      form.category = value
    }
  },
})
const seasonPickerValue = computed({
  get: () => [form.season],
  set: (values: string[]) => {
    const value = values[0]
    if (value) {
      form.season = value
    }
  },
})

function chooseImage() {
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: (result) => {
      form.image = result.tempFilePaths[0] ?? ''
    },
  })
}

async function savePiece() {
  const result = await formRef.value?.validate()
  if (!result?.valid) {
    return
  }
  uni.showToast({ title: '衣物已添加', icon: 'success' })
  setTimeout(() => uni.navigateBack(), 500)
}
</script>

<template>
  <view class="add-page">
    <view class="intro"><text class="eyebrow">NEW PIECE</text><text class="title">添加一件门店衣物</text><text class="desc">补充基础信息，方便后续搭配和查找。</text></view>

    <view class="photo-card" @click="chooseImage"><image v-if="form.image" class="preview-image" :src="form.image" mode="aspectFill" /><view v-else class="photo-placeholder"><text class="photo-icon">＋</text><text class="photo-title">添加衣物照片</text><text class="photo-note">拍照或从相册选择</text></view></view>

    <wd-form
      ref="formRef"
      class="form-card"
      :model="form"
      :schema="formSchema"
      error-type="toast"
      asterisk-position="end"
      border
    >
      <wd-form-item title="衣物名称" prop="name" required title-width="75px">
        <wd-input v-model="form.name" placeholder="例如：亚麻混纺衬衫" :maxlength="140" />
      </wd-form-item>
      <wd-form-item title="颜色备注" prop="color" title-width="75px">
        <wd-input v-model="form.color" placeholder="例如：米白、炭灰" :maxlength="140" />
      </wd-form-item>
      <wd-form-item title="类别" prop="category" :value="form.category" is-link clickable title-width="75px" @click="categoryPickerVisible = true" />
      <wd-form-item title="季节" prop="season" :value="form.season" is-link clickable title-width="75px" @click="seasonPickerVisible = true" />
    </wd-form>
    <wd-picker v-model="categoryPickerValue" v-model:visible="categoryPickerVisible" :columns="categoryOptions" title="选择类别" />
    <wd-picker v-model="seasonPickerValue" v-model:visible="seasonPickerVisible" :columns="seasonOptions" title="选择季节" />

    <wd-button
      class="save-button"
      type="primary"
      size="large"
      round
      @click="savePiece"
    >
      保存衣物 ↗
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.add-page{--wot-cell-bg:#fff;--wot-cell-padding:24rpx 0;--wot-cell-title-font-size:27rpx;--wot-cell-title-color:#252b25;--wot-cell-border-color:#f0f1ec;--wot-cell-value-color:#536751;--wot-button-primary-bg:#435b49;--wot-button-primary-bg-active:#354a38;--wot-button-height-large:44px;--wot-button-font-size-large:30rpx;min-height:100vh;padding:34rpx 32rpx 170rpx;background:#f1f1f1;color:#252b25;box-sizing:border-box}.intro{display:flex;flex-direction:column}.eyebrow{font-size:23rpx;color:#8a938a;letter-spacing:2rpx}.title{margin-top:14rpx;font-size:40rpx;line-height:1.3;font-weight:650}.desc{margin-top:12rpx;font-size:26rpx;line-height:1.5;color:#818a81}.photo-card{height:300rpx;margin-top:30rpx;overflow:hidden;border-radius:18rpx;background:#e9ebe4}.preview-image{width:100%;height:100%}.photo-placeholder{height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#798579}.photo-icon{font-size:54rpx;line-height:1}.photo-title{margin-top:16rpx;font-size:29rpx}.photo-note{margin-top:8rpx;font-size:23rpx;color:#9aa39a}.form-card{margin-top:28rpx;overflow:hidden;border:1px solid #e9ede9;border-radius:18rpx;background:#fff}.save-button{position:fixed;left:32rpx;right:32rpx;bottom:calc(66px + env(safe-area-inset-bottom));width:auto;margin:0;--wot-button-radius-main:45rpx;box-shadow:0 8rpx 22rpx #354a3826}
.form-card {
  --wot-cell-padding: 24rpx;
  --wot-cell-border-margin-horizontal: 24rpx;
}
</style>
