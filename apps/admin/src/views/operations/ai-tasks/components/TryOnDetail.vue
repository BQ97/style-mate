<script setup lang="ts">
import { NAlert, NEmpty, NImage } from 'naive-ui';
import type { SafeAiTaskDetail } from '@/utils/adminAiTasks';
import { getAiTaskImgUrl } from '@/utils/adminAiTaskImages';
import ModelRequestList from './ModelRequestList.vue';

defineProps<{ detail: SafeAiTaskDetail }>();
</script>

<template>
	<div class="space-y-2 p-2">
		<NAlert
			v-if="detail.status === 'failed'"
			type="error"
			title="任务失败"
			:content="detail.errorMessage ?? '任务执行失败'"
		/>
		<section>
			<h3 class="mb-2 font-medium">来源素材（原始上传）</h3>
			<div class="flex flex-wrap gap-2">
				<div v-if="detail.businessDetail.subjectImage" class="space-y-1">
					<NImage
						:src="getAiTaskImgUrl(detail.businessDetail.subjectImage)"
						:width="96"
						:height="96"
						object-fit="cover"
						class="size-[96px] rounded"
					/>
					<div class="text-xs text-gray-500">来源人像</div>
				</div>
				<div
					v-for="(src, index) in detail.businessDetail.garmentImages"
					:key="`${src}-${index}`"
					class="space-y-1"
				>
					<NImage
						:src="getAiTaskImgUrl(src)"
						:width="96"
						:height="96"
						object-fit="cover"
						class="size-[96px] rounded"
					/>
					<div class="text-xs text-gray-500">来源衣物 {{ index + 1 }}</div>
				</div>
				<NEmpty
					v-if="
						!detail.businessDetail.subjectImage &&
						detail.businessDetail.garmentImages.length === 0
					"
					description="来源素材未留存"
				/>
			</div>
		</section>
		<section v-if="detail.status !== 'failed'">
			<h3 class="mb-2 font-medium">生成结果</h3>
			<NImage
				v-if="detail.businessDetail.imageRef"
				:src="getAiTaskImgUrl(detail.businessDetail.imageRef)"
				:width="96"
				:height="96"
				object-fit="cover"
				class="size-[96px] rounded"
			/>
			<NEmpty v-else description="结果图片未提供" />
		</section>
		<ModelRequestList :model-calls="detail.modelCalls" :show-tps="false" />
	</div>
</template>
