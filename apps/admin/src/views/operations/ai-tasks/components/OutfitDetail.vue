<script setup lang="ts">
import { NAlert, NCard, NEmpty, NImage } from 'naive-ui';
import type { SafeAiTaskDetail } from '@/utils/adminAiTasks';
import { getAiTaskImgUrl } from '@/utils/adminAiTaskImages';
import ModelRequestList from './ModelRequestList.vue';

defineProps<{ detail: SafeAiTaskDetail }>();

function formatValue(value: unknown): string {
	if (value === null || value === undefined || value === '') return '未提供';
	if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
		return String(value);
	}
	return '未提供';
}

function isRecord(value: unknown): value is Record<string, unknown> {
	return typeof value === 'object' && value !== null && !Array.isArray(value);
}
</script>

<template>
	<div class="space-y-1.5 p-1">
		<NAlert
			v-if="detail.status === 'failed'"
			type="error"
			title="任务失败"
			:content="detail.errorMessage ?? '任务执行失败'"
		/>
		<section v-else-if="detail.operation === 'mannequin_render'">
			<h3 class="mb-1 font-medium">来源素材（原始上传）</h3>
			<div class="mb-2 flex flex-wrap gap-2">
				<div v-if="detail.businessDetail.subjectImage" class="space-y-1">
					<NImage
						:src="getAiTaskImgUrl(detail.businessDetail.subjectImage)"
						:width="64"
						:height="64"
						object-fit="cover"
						class="size-[64px] rounded"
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
						:width="64"
						:height="64"
						object-fit="cover"
						class="size-[64px] rounded"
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
			<h3 class="mb-1 font-medium">假人展示图</h3>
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
		<section v-else>
			<h3 class="mb-1 font-medium">方案说明</h3>
			<p class="text-sm leading-5">
				{{ detail.businessDetail.description ?? '方案说明未提供' }}
			</p>
			<p class="mt-1 text-xs text-gray-500">纯文字方案，无图生图输入或输出</p>
		</section>
		<section v-if="detail.status !== 'failed' && detail.operation !== 'mannequin_render'">
			<h3 class="mb-1 font-medium">方案单品</h3>
			<NEmpty v-if="detail.businessDetail.items.length === 0" description="方案单品未提供" />
			<div v-else class="grid gap-1.5 sm:grid-cols-3 xl:grid-cols-6">
				<NCard
					v-for="(item, index) in detail.businessDetail.items"
					:key="index"
					size="small"
					:bordered="true"
					class="outfit-item-card"
				>
					<template v-if="isRecord(item)">
						<div class="flex items-start gap-2">
							<NImage
								v-if="
									item.garment_image_url ||
									item.garment_image_ref ||
									item.image_ref ||
									item.image
								"
								:src="
									getAiTaskImgUrl(
										String(
											item.garment_image_url ??
												item.garment_image_ref ??
												item.image_ref ??
												item.image
										)
									)
								"
								:width="48"
								:height="48"
								object-fit="cover"
								class="size-[48px] shrink-0 rounded"
							/>
							<div
								v-else
								class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-gray-50 text-[10px] leading-3 text-gray-400"
							>
								暂无图片
							</div>
							<div class="min-w-0 flex-1">
								<div class="text-sm font-medium leading-5">
									{{
										formatValue(
											item.position ?? item.location ?? `单品 ${index + 1}`
										)
									}}
								</div>
								<p class="mt-0.5 text-xs leading-4 text-gray-600">
									{{
										formatValue(item.reason ?? item.description ?? '理由未提供')
									}}
								</p>
							</div>
						</div>
					</template>
					<span v-else>方案单品未提供</span>
				</NCard>
			</div>
		</section>
		<ModelRequestList :model-calls="detail.modelCalls" />
	</div>
</template>

<style scoped>
.outfit-item-card :deep(.n-card__content) {
	padding: 8px;
}
</style>
