<script setup lang="ts">
import { NEmpty, NImage, NImageGroup } from 'naive-ui';
import type { SafeAiModelCall } from '@/utils/adminAiTasks';
import {
	getAiModelCallRequestImages,
	getProcessedAttachmentDisplay,
} from '@/utils/adminAiTasks';
import { getAiTaskImgUrl } from '@/utils/adminAiTaskImages';

withDefaults(
	defineProps<{
		modelCalls: SafeAiModelCall[];
		showTps?: boolean;
	}>(),
	{
		showTps: true,
	}
);

function formatSeconds(value: number | null): string {
	return value === null ? '-' : (value / 1000).toFixed(2);
}

function formatTokens(value: number | null): string {
	if (value === null) return '-';
	return value >= 1000 ? `${(value / 1000).toFixed(1)}K` : String(value);
}

function formatTps(outputTokens: number | null, totalMs: number | null): string {
	if (outputTokens === null || totalMs === null || totalMs <= 0) return '-';
	return (outputTokens / (totalMs / 1000)).toFixed(1);
}
</script>

<template>
	<section class="space-y-2">
		<h3 class="font-medium">模型请求（{{ modelCalls.length }} 次）</h3>
		<NEmpty v-if="modelCalls.length === 0" description="暂无逐次模型调用记录。" />
		<div v-else class="grid gap-2 lg:grid-cols-2">
			<article
				v-for="(call, index) in modelCalls"
				:key="`${call.attemptId ?? 'none'}-${call.stepNumber ?? index}-${call.sentAt ?? ''}`"
				class="rounded bg-gray-50/70 p-2"
			>
				<div class="flex items-center justify-between gap-2 text-xs">
					<span class="font-medium">请求 {{ (call.stepNumber ?? index) + 1 }}</span>
					<span class="truncate text-gray-600">
						{{ call.provider ?? '未提供' }} / {{ call.model ?? '未提供' }}
					</span>
				</div>
				<div
					v-if="getAiModelCallRequestImages(call).length"
					class="mt-1.5 flex flex-wrap gap-1.5"
				>
					<NImageGroup>
						<NImage
							v-for="(src, imageIndex) in getAiModelCallRequestImages(call)"
							:key="`${src}-${imageIndex}`"
							:src="getAiTaskImgUrl(src)"
							:width="40"
							:height="40"
							object-fit="cover"
							class="size-[40px] rounded"
						/>
					</NImageGroup>
				</div>
				<div
					v-else-if="call.operation === 'try_on' || call.operation === 'mannequin_render'"
					class="mt-1.5 text-xs text-gray-500"
				>
					{{ getProcessedAttachmentDisplay(call).label }}
				</div>
				<div class="mt-1.5">
					<div class="mb-1 text-xs text-gray-500">完整提示词</div>
					<div class="max-h-50 overflow-auto whitespace-pre-wrap text-xs leading-5">
						{{ call.finalPrompt ?? '未提供' }}
					</div>
				</div>
				<div class="mt-1.5 grid grid-cols-2 gap-x-3 gap-y-1 text-xs sm:grid-cols-3">
					<span>输入 Token：{{ formatTokens(call.inputTokens) }}</span>
					<span>输出 Token：{{ formatTokens(call.outputTokens) }}</span>
					<span class="col-span-2 sm:col-span-1">
						首字：{{ formatSeconds(call.firstByteMs) }}s / 总：{{
							formatSeconds(call.totalMs)
						}}s
						<template v-if="showTps">
							/ TPS：{{ formatTps(call.outputTokens, call.totalMs) }} tok/s
						</template>
					</span>
				</div>
			</article>
		</div>
	</section>
</template>
