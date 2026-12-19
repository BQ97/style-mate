<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '使用说明与隐私' } })

const steps = [
  { title: '入店', description: '员工需要加入门店并通过身份核验，才能管理本店衣物和方案。' },
  { title: '衣物识别', description: '拍摄一件衣物，识别结果是待确认草稿；核对并修改属性后，才能加入衣橱。识别失败可以重试或手动录入。' },
  { title: '数字衣橱', description: '可以手动录入衣物，照片不是保存的前提。需要生成图片时，无照片的衣物须先补图。' },
  { title: 'AI 搭配', description: '用本店有权衣物生成方案，先确认文字和单品并保存；假人展示图另行生成，失败不影响已保存方案。' },
  { title: '本人照片试穿', description: '试穿是独立的可选步骤。顾客主动提供并授权本人照片，结果只供任务发起员工查看。' },
]
</script>

<template>
  <view class="min-h-screen bg-[#f1f1f1] px-4 pb-20 pt-5 text-[#252b25]">
    <text class="block text-2xl font-semibold">使用说明</text>
    <view v-for="step in steps" :key="step.title" class="mt-4 rounded-xl bg-white p-5">
      <text class="block text-base font-semibold">{{ step.title }}</text>
      <text class="mt-2 block text-sm text-[#68756a] leading-6">{{ step.description }}</text>
    </view>
    <view class="mt-6 rounded-xl bg-[#e9ede9] p-5">
      <text class="block text-base font-semibold">照片与结果</text>
      <text class="mt-2 block text-sm text-[#68756a] leading-6">衣物图、假人展示图和本人试穿照用途不同。未提供本人照片，也能管理衣物、生成文字方案和查看假人展示图。试穿照片会发送给图片供应商；照片和结果存储于公开存储，持有直链者无需登录即可访问。删除试穿任务不会自动删除上传原图。</text>
    </view>
  </view>
</template>
