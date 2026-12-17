<template>
	<div v-if="mediaList.length" class="flex flex-wrap items-start gap-3">
		<div
			v-for="(media, index) in mediaList"
			:key="media.key"
			class="group relative cursor-pointer overflow-hidden rounded-lg bg-slate-100"
			@click="openPreview(index)"
			:style="sizeStyle"
		>
			<n-image
				v-if="media.type === 'image'"
				:src="media.src"
				:preview-disabled="true"
				object-fit="cover"
				class="h-full w-full transition-transform duration-200 group-hover:scale-105"
			/>

			<div v-else class="relative h-full w-full bg-black">
				<video
					:src="media.src"
					muted
					playsinline
					preload="metadata"
					class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
				>
					当前浏览器不支持视频预览
				</video>
				<div class="absolute inset-0 flex items-center justify-center bg-black/25">
					<div
						class="flex h-10 w-10 items-center justify-center rounded-full bg-white/85 text-slate-700 shadow-sm"
					>
						<n-icon size="24">
							<PlayCircleOutline />
						</n-icon>
					</div>
				</div>
			</div>
		</div>

		<MediaPreview ref="mediaPreviewRef" :urls="props.urls" />
	</div>
</template>

<script setup lang="ts">
import { PlayCircleOutline } from '@vicons/ionicons5';
import MediaPreview from './MediaPreview.vue';
import { formatedMediaList } from './helper';

const props = withDefaults(
	defineProps<{
		urls: string[];
		size?: number;
	}>(),
	{
		size: 104,
	}
);

const sizeStyle = computed(() => {
	return {
		width: `${props.size}px`,
		height: `${props.size}px`,
	};
});

const mediaPreviewRef = useTemplateRef('mediaPreviewRef');

const mediaList = formatedMediaList(() => props.urls);

function openPreview(index: number) {
	mediaPreviewRef.value?.openPreview(index);
}
</script>
