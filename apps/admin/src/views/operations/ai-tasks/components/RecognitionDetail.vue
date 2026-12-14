<script setup lang="ts">
import { computed } from 'vue';
import { NAlert, NEmpty, NImage, NImageGroup, NTag } from 'naive-ui';
import type { SafeAiTaskDetail } from '@/utils/adminAiTasks';
import { getGarmentAttributeEntries } from '@/utils/adminAiTasks';
import { getAiTaskImgUrl } from '@/utils/adminAiTaskImages';
import ModelRequestList from './ModelRequestList.vue';

const props = defineProps<{ detail: SafeAiTaskDetail }>();

const attributeEntries = computed(() =>
	getGarmentAttributeEntries(props.detail.businessDetail.attributes)
);
</script>

<template>
	<div class="space-y-2 p-2">
		<NAlert
			v-if="detail.status === 'failed'"
			type="error"
			title="任务失败"
			:content="detail.errorMessage ?? '任务执行失败'"
		/>
		<section v-if="detail.status !== 'failed'">
			<h3 class="mb-2 font-medium">衣物属性</h3>
			<div v-if="attributeEntries.length" class="flex flex-wrap gap-1.5">
				<NTag
					v-for="attribute in attributeEntries"
					:key="attribute.key"
					size="small"
					type="default"
					:bordered="false"
					class="!px-2"
				>
					<span class="text-gray-500">{{ attribute.label }}</span>
					<span class="ml-1 text-gray-800">{{ attribute.value }}</span>
				</NTag>
			</div>
			<NEmpty v-else description="衣物属性未提供" />
		</section>
		<section v-if="detail.status !== 'failed' && detail.businessDetail.garmentImages.length">
			<h3 class="mb-2 font-medium">衣物图片</h3>
			<div class="flex flex-wrap gap-2">
				<NImageGroup>
					<NImage
						v-for="(src, index) in detail.businessDetail.garmentImages"
						:key="`${src}-${index}`"
						:src="getAiTaskImgUrl(src)"
						:width="64"
						:height="64"
						object-fit="cover"
						class="size-[64px] rounded"
					/>
				</NImageGroup>
			</div>
		</section>
		<ModelRequestList :model-calls="detail.modelCalls" />
	</div>
</template>
