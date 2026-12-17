<template>
	<n-modal
		v-model:show="show"
		class="w-[92vw] max-w-[1100px] bg-transparent shadow-none"
		:mask-closable="true"
		:trap-focus="false"
	>
		<div class="relative overflow-hidden rounded-2xl bg-black px-6 py-8">
			<button
				type="button"
				class="absolute right-4 top-4 z-20 flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-white transition-colors hover:bg-white/20"
				aria-label="关闭预览"
				@click="closePreview"
			>
				<n-icon size="22">
					<CloseOutline />
				</n-icon>
			</button>

			<button
				v-if="canSwitch"
				type="button"
				class="absolute left-4 top-1/2 z-20 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition-colors hover:bg-white/20"
				aria-label="上一项"
				@click="goPrev"
			>
				<n-icon size="24">
					<ChevronBackOutline />
				</n-icon>
			</button>

			<button
				v-if="canSwitch"
				type="button"
				class="absolute right-4 top-1/2 z-20 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition-colors hover:bg-white/20"
				aria-label="下一项"
				@click="goNext"
			>
				<n-icon size="24">
					<ChevronForwardOutline />
				</n-icon>
			</button>

			<div class="flex min-h-[70vh] items-center justify-center">
				<n-image
					v-if="currentMedia?.type === 'image'"
					:src="currentMedia.src"
					:preview-disabled="true"
					object-fit="contain"
					class="max-h-[78vh] max-w-full"
				/>

				<video
					v-else-if="currentMedia"
					:key="currentMedia.src"
					:src="currentMedia.src"
					controls
					autoplay
					playsinline
					class="max-h-[78vh] max-w-full rounded-xl bg-black"
				>
					当前浏览器不支持视频预览
				</video>
			</div>

			<div
				v-if="currentMedia"
				class="absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-white/10 px-4 py-1.5 text-sm text-white backdrop-blur-sm"
			>
				{{ currentIndex + 1 }} / {{ mediaList.length }}
				<span class="mx-2 text-white/50">|</span>
				{{ currentMedia.type === 'video' ? '视频' : '图片' }}
			</div>
		</div>
	</n-modal>
</template>

<script setup lang="ts">
import { ChevronBackOutline, ChevronForwardOutline, CloseOutline } from '@vicons/ionicons5';
import { formatedMediaList } from './helper';

const props = defineProps<{
	urls: string[];
}>();

const show = ref(false);
const currentIndex = ref(0);

const mediaList = formatedMediaList(() => props.urls);

const currentMedia = computed(() => mediaList.value[currentIndex.value] ?? null);
const canSwitch = computed(() => mediaList.value.length > 1);

watchEffect(() => {
	if (!mediaList.value.length) {
		show.value = false;
		currentIndex.value = 0;
		return;
	}

	if (currentIndex.value > mediaList.value.length - 1) {
		currentIndex.value = mediaList.value.length - 1;
	}
});

function openPreview(index: number | string | undefined | null) {
	if (mediaList.value.length === 0) {
		return;
	}
	if (index) {
		if (typeof index === 'string') {
			const idx = mediaList.value.findIndex((item) => item.src === index);
			currentIndex.value = idx !== -1 ? idx : 0;
		} else {
			if (props.urls[index]) {
				currentIndex.value = index;
			} else {
				currentIndex.value = 0;
			}
		}
	} else {
		currentIndex.value = 0;
	}

	show.value = true;
}

function closePreview() {
	show.value = false;
}

function goPrev() {
	if (!mediaList.value.length) {
		return;
	}

	currentIndex.value = (currentIndex.value - 1 + mediaList.value.length) % mediaList.value.length;
}

function goNext() {
	if (!mediaList.value.length) {
		return;
	}

	currentIndex.value = (currentIndex.value + 1) % mediaList.value.length;
}

defineExpose({
	openPreview,
});
</script>
