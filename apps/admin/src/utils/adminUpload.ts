const ADMIN_IMAGE_EXTENSIONS: Record<string, readonly string[]> = {
	'image/jpeg': ['jpg', 'jpeg'],
	'image/png': ['png'],
	'image/webp': ['webp'],
};

export interface AdminUploadFile {
	name: string;
	size: number;
	type: string;
}

export function validateAdminUploadFile(file: AdminUploadFile, maxSizeMB = 10): string | null {
	const extension = file.name.split('.').pop()?.toLowerCase();
	if (!extension || !ADMIN_IMAGE_EXTENSIONS[file.type]?.includes(extension)) {
		return '仅支持 JPG、PNG 或 WebP 图片';
	}

	const maximumSize = Math.min(Number.isFinite(maxSizeMB) && maxSizeMB > 0 ? maxSizeMB : 10, 10);
	const maximumBytes = maximumSize * 1024 * 1024;
	if (
		!Number.isFinite(file.size) ||
		file.size <= 0 ||
		!Number.isFinite(maximumBytes) ||
		maximumBytes <= 0 ||
		file.size > maximumBytes
	) {
		return `图片大小不能超过 ${maximumSize} MB`;
	}

	return null;
}
