import { computed } from 'vue';
import { getImgUrl } from '@/utils';
import { isImageUrl, isVideoUrl } from '@/utils/is';

type MediaType = 'image' | 'video';

export interface MediaItem {
	key: string;
	src: string;
	type: MediaType;
}

export function formatedMediaList(urls: () => string[]) {
	return computed(() =>
		urls()
			.filter((url) => Boolean(url))
			.map((url, index) => ({
				key: `${url}-${index}`,
				src: getImgUrl(url),
				type: inferMediaType(url),
			}))
	);
}

export function inferMediaType(url: string): MediaType {
	if (isImageUrl(url)) {
		return 'image';
	}

	if (isVideoUrl(url)) {
		return 'video';
	}

	return 'image';
}
