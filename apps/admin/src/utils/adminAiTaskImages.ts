import { getImgUrl } from '@/utils';
import { normalizeAiTaskImageUrl } from './adminAiTaskImageUrl';

export function getAiTaskImgUrl(source: string): string {
	return getImgUrl(normalizeAiTaskImageUrl(source, window.location.origin));
}
