import JSZip from 'jszip';
import { getImgUrl } from '.';

/**
 * 根据文件URL获取文件名
 * @param url 文件URL
 */
export function getFileName(url: string): string {
	if (!url) return 'download';

	const num = url.lastIndexOf('/') + 1;
	const fileName = url.substring(num);
	return decodeURI(fileName.split('?')[0].split('#')[0]);
}

/**
 * 下载文件（Blob或URL）
 * @param blob Blob对象或文件URL
 * @param fileName 下载文件名（可选）
 */
export function downloadFile(blob: Blob | string, fileName?: string): boolean {
	if (!blob) {
		console.error('下载失败：参数为空');
		return false;
	}

	try {
		const objectUrl = typeof blob === 'string' ? blob : URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = objectUrl;
		a.download = fileName || getFileName(objectUrl);
		a.style.display = 'none';

		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);

		if (typeof blob !== 'string') {
			setTimeout(() => URL.revokeObjectURL(objectUrl), 100);
		}
		return true;
	} catch (error) {
		console.error('下载失败:', error);
		return false;
	}
}

/**
 * 通过URL下载图片（增强版）
 * @param options 配置项
 */
export function downloadImageByUrl(options: {
	url: string;
	target?: '_self' | '_blank';
	fileName?: string;
}): Promise<boolean> {
	return new Promise((resolve) => {
		try {
			const { url, target = '_blank', fileName } = options;
			const isSameOrigin = new URL(url).origin === location.origin;

			if (isSameOrigin) {
				const img = new Image();
				img.crossOrigin = 'anonymous';
				img.src = url;

				img.onload = () => {
					const canvas = document.createElement('canvas');
					canvas.width = img.width;
					canvas.height = img.height;

					const ctx = canvas.getContext('2d');
					if (!ctx) {
						resolve(false);
						return;
					}

					ctx.drawImage(img, 0, 0);
					canvas.toBlob((blob) => {
						if (blob) {
							resolve(downloadFile(blob, fileName));
						} else {
							resolve(false);
						}
					}, 'image/jpeg');
				};

				img.onerror = () => resolve(false);
			} else {
				if (target === '_self') {
					resolve(downloadFile(url, fileName));
				} else {
					window.open(url.includes('?') ? url : `${url}?download`, target);
					resolve(true);
				}
			}
		} catch (error) {
			console.error('下载失败:', error);
			resolve(false);
		}
	});
}

export async function downloadFiles(fileURIs: string[], dirName: string) {
	const zip = new JSZip();
	const folder = zip.folder(dirName);
	for (const fileURI of fileURIs) {
		const fileName = getFileName(fileURI);
		const resp = await fetch(getImgUrl(fileURI));
		const blob = await resp.arrayBuffer();
		folder?.file(fileName, blob);
	}

	const content = await zip.generateAsync({ type: 'blob' });
	return downloadFile(content, `${dirName}.zip`);
}
