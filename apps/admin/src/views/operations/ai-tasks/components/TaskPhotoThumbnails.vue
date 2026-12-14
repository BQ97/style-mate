<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { NImage, NImageGroup } from 'naive-ui';
import { getAiTaskImgUrl } from '@/utils/adminAiTaskImages';

const props = withDefaults(
	defineProps<{
		sources: string[];
		emptyText?: string;
	}>(),
	{
		emptyText: '无照片',
	}
);

const failedUrls = ref(new Set<string>());
const urls = computed(() => [...new Set(props.sources.map(getAiTaskImgUrl))]);
const visibleUrls = computed(() => urls.value.filter((url) => !failedUrls.value.has(url)));

watch(urls, () => {
	failedUrls.value = new Set();
});

function markFailed(url: string) {
	failedUrls.value = new Set([...failedUrls.value, url]);
}
</script>

<template>
	<div v-if="visibleUrls.length" class="flex flex-wrap gap-1">
		<NImageGroup v-if="visibleUrls.length > 1">
			<NImage
				v-for="url in visibleUrls"
				:key="url"
				:src="url"
				:width="64"
				:height="64"
				object-fit="cover"
				class="rounded size-[64px]"
				@error="markFailed(url)"
			/>
		</NImageGroup>
		<NImage
			v-else
			:src="visibleUrls[0]"
			:width="64"
			:height="64"
			object-fit="cover"
			class="rounded size-[64px]"
			@error="markFailed(visibleUrls[0])"
		/>
	</div>
	<span v-else class="text-gray-400">{{ emptyText }}</span>
</template>
