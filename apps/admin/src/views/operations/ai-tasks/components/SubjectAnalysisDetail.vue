<script setup lang="ts">
import { NAlert, NImage, NTag } from 'naive-ui';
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

function formatAppearanceGender(value: 'male' | 'female' | 'unknown' | null): string {
	if (value === 'male') return '男';
	if (value === 'female') return '女';
	if (value === 'unknown') return '无法判断';
	return '未提供';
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
		<section v-else>
			<h3 class="mb-1 font-medium">主体分析</h3>
			<NImage
				v-if="detail.businessDetail.subjectImage"
				:src="getAiTaskImgUrl(detail.businessDetail.subjectImage)"
				:width="64"
				:height="64"
				object-fit="cover"
				class="size-[64px] rounded"
			/>
			<div class="flex flex-wrap gap-1.5">
				<NTag size="small" type="default" :bordered="false" class="!px-2">
					<span class="text-gray-500">性别</span>
					<span class="ml-1 text-gray-800">
						{{ formatAppearanceGender(detail.businessDetail.appearanceGender) }}
					</span>
				</NTag>
				<NTag size="small" type="default" :bordered="false" class="!px-2">
					<span class="text-gray-500">姿态</span>
					<span class="ml-1 text-gray-800">
						{{ formatValue(detail.businessDetail.pose) }}
					</span>
				</NTag>
				<NTag size="small" type="default" :bordered="false" class="!px-2">
					<span class="text-gray-500">构图</span>
					<span class="ml-1 text-gray-800">
						{{ formatValue(detail.businessDetail.framing) }}
					</span>
				</NTag>
				<NTag size="small" type="default" :bordered="false" class="!px-2">
					<span class="text-gray-500">背景</span>
					<span class="ml-1 text-gray-800">
						{{ formatValue(detail.businessDetail.background) }}
					</span>
				</NTag>
				<NTag size="small" type="default" :bordered="false" class="!px-2">
					<span class="text-gray-500">当前服装</span>
					<span class="ml-1 text-gray-800">
						{{ formatValue(detail.businessDetail.currentClothing) }}
					</span>
				</NTag>
			</div>
		</section>
		<ModelRequestList :model-calls="detail.modelCalls" />
	</div>
</template>
