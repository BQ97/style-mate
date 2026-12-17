import type { App, Component, Plugin } from 'vue';
import { NTag } from 'naive-ui';
import { PageEnum } from '@/enums/pageEnum';
import { isObject } from './is/index';
import { cloneDeep } from 'lodash';
import { uploadFile } from '@/api/system/upload';
import { format } from 'date-fns';

export { renderIcon } from './icon';

const globSetting = useGlobSetting();

export function substr_replace(string: string, replace: string, start: number, end?: number) {
	if (end === undefined || end > string.length) {
		end = string.length;
	}

	if (start > end) {
		[start, end] = [end, start];
	}

	return `${string.substring(0, start)}${replace}${string.substring(end)}`;
}

export function encryptString(string: string, start: number, end?: number) {
	if (!string) {
		return '';
	}
	if (end === undefined || end > string.length) {
		end = string.length;
	}
	return substr_replace(string, '*'.repeat(end - start), start, end);
}

export function encryptTel(mobile: string) {
	return encryptString(mobile, 3, 7);
}
export function banknoCard(bankno: string) {
	return encryptString(bankno, 2, 13);
}
export function encryptIdcard(idcard: string) {
	return encryptString(idcard, 2, 17);
}

/**
 * render new Tag
 * */
const newTagColors = { color: '#f90', textColor: '#fff', borderColor: '#f90' };
export function renderNew(type = 'warning', text = 'New', color: object = newTagColors) {
	return () =>
		h(
			NTag as any,
			{
				type,
				round: true,
				size: 'small',
				color,
			},
			{ default: () => text }
		);
}

/**
 * 递归组装菜单格式
 */
export function generatorMenu(routerMap: Array<any>) {
	return filterRouter(routerMap).map((item) => {
		const isRoot = isRootRouter(item);
		const info = isRoot ? item.children[0] : item;
		const currentMenu = {
			...info,
			...info.meta,
			label: info.meta?.title,
			key: info.name,
			icon: isRoot ? item.meta?.icon : info.meta?.icon,
		};
		// 是否有子菜单，并递归处理
		if (info.children && info.children.length > 0) {
			// Recursion
			currentMenu.children = generatorMenu(info.children);
		}
		return currentMenu;
	});
}

/**
 * 混合菜单
 * */
export function generatorMenuMix(routerMap: Array<any>, routerName: string, location: string) {
	const cloneRouterMap = cloneDeep(routerMap);
	const newRouter = filterRouter(cloneRouterMap);
	if (location === 'header') {
		const firstRouter: any[] = [];
		newRouter.forEach((item) => {
			const isRoot = isRootRouter(item);
			const info = isRoot ? item.children[0] : item;
			info.children = undefined;
			const currentMenu = {
				...info,
				...info.meta,
				label: info.meta?.title,
				key: info.name,
			};
			firstRouter.push(currentMenu);
		});
		return firstRouter;
	}
	return getChildrenRouter(newRouter.filter((item) => item.name === routerName));
}

/**
 * 递归组装子菜单
 * */
export function getChildrenRouter(routerMap: Array<any>) {
	return filterRouter(routerMap).map((item) => {
		const isRoot = isRootRouter(item);
		const info = isRoot ? item.children[0] : item;
		const currentMenu = {
			...info,
			...info.meta,
			label: info.meta?.title,
			key: info.name,
		};
		// 是否有子菜单，并递归处理
		if (info.children && info.children.length > 0) {
			// Recursion
			currentMenu.children = getChildrenRouter(info.children);
		}
		return currentMenu;
	});
}

/**
 * 判断根路由 Router
 * */
export function isRootRouter(item) {
	return (
		item.meta?.alwaysShow !== true &&
		item.children?.filter((c) => c.meta?.hidden !== true).length === 1
	);
}

/**
 * 排除Router
 * */
export function filterRouter(routerMap: Array<any>) {
	return routerMap.filter((item) => {
		return (
			(item.meta?.hidden || false) != true &&
			!['/:path(.*)*', '/', PageEnum.REDIRECT, PageEnum.BASE_LOGIN].includes(item.path)
		);
	});
}

export const withInstall = <T>(component: Component, alias?: string) => {
	const comp = component as any;
	comp.install = (app: App) => {
		app.component(comp.name || comp.displayName, component);
		if (alias) {
			app.config.globalProperties[alias] = component;
		}
	};
	return component as T & Plugin;
};

/**
 *  找到对应的节点
 * */
let result = null;
export function getTreeItem(data: any[], key?: string | number): any {
	data.map((item) => {
		if (item.key === key) {
			result = item;
		} else {
			if (item.children && item.children.length) {
				getTreeItem(item.children, key);
			}
		}
	});
	return result;
}

/**
 *  找到所有节点
 * */
const treeAll: any[] = [];
export function getTreeAll(data: any[]): any[] {
	data.map((item) => {
		treeAll.push(item.key);
		if (item.children && item.children.length) {
			getTreeAll(item.children);
		}
	});
	return treeAll;
}

// dynamic use hook props
export function getDynamicProps<U>(props: Recordable): Partial<U> {
	const ret: Recordable = {};

	Object.keys(props).map((key) => {
		ret[key] = unref(props[key]);
	});

	return ret as Partial<U>;
}

export function deepMerge<T = any>(src: any = {}, target: any = {}): T {
	let key: string;
	for (key in target) {
		src[key] = isObject(src[key]) ? deepMerge(src[key], target[key]) : (src[key] = target[key]);
	}
	return src;
}

/**
 * Sums the passed percentage to the R, G or B of a HEX color
 * @param {string} color The color to change
 * @param {number} amount The amount to change the color by
 * @returns {string} The processed part of the color
 */
function addLight(color: string, amount: number) {
	const cc = parseInt(color, 16) + amount;
	const c = cc > 255 ? 255 : cc;
	return c.toString(16).length > 1 ? c.toString(16) : `0${c.toString(16)}`;
}

/**
 * Lightens a 6 char HEX color according to the passed percentage
 * @param {string} color The color to change
 * @param {number} amount The amount to change the color by
 * @returns {string} The processed color represented as HEX
 */
export function lighten(color: string, amount: number) {
	color = color.indexOf('#') >= 0 ? color.substring(1, color.length) : color;
	amount = Math.trunc((255 * amount) / 100);
	return `#${addLight(color.substring(0, 2), amount)}${addLight(color.substring(2, 4), amount)}${addLight(color.substring(4, 6), amount)}`;
}

/**
 * 判断是否 url
 * */
export function isUrl(url: string) {
	return /(^http|https:\/\/)/g.test(url);
}

// //组装完整图片地址
export function getImgUrl(url: string | undefined | null): string {
	const { imgUrl, baseUrl } = globSetting;

	if (!url) {
		return new URL('@/assets/images/exception/404.svg', import.meta.url).href;
	}

	const regex = new RegExp(`^(data:image/[^;]+;base64|http[s]?://|${imgUrl})`);

	return regex.test(url) ? url : `${baseUrl}${imgUrl}${url}`;
}

export function toFixed(number: number, fractionDigits: number = 2) {
	return (number / 100).toFixed(fractionDigits);
}

export function formatDateFromTimeStamp(timestamp: number, F: string = 'yyyy-MM-dd HH:mm') {
	return format(timestamp * 1000, F);
}

export function keyDownEnter(event: KeyboardEvent) {
	return event.key === 'Enter';
}

export function array2Map<T extends readonly any[] | any[], K extends keyof T[number]>(
	array: T,
	key: K
): ArrayToMap<T, K> {
	return array.reduce((map, item) => {
		map[item[key]] = { ...item };
		return map;
	}, {});
}

export function compressImage(file: File, quality: number = 0.8): Promise<File> {
	return new Promise((resolve) => {
		const fileReader = new FileReader();
		const image = new Image();

		fileReader.readAsDataURL(file);

		fileReader.onload = (e) => {
			image.src = e.target?.result as string;
		};

		const canvas = document.createElement('canvas');
		const context = canvas.getContext('2d');
		// base64地址图片加载完毕后
		image.onload = () => {
			// 图片原始尺寸
			const originWidth = image.width;
			const originHeight = image.height;
			// 最大尺寸限制
			const maxWidth = 800,
				maxHeight = 800;
			// 目标尺寸
			let targetWidth = originWidth,
				targetHeight = originHeight;
			// 图片尺寸超过400x400的限制
			if (originWidth > maxWidth || originHeight > maxHeight) {
				if (originWidth / originHeight > maxWidth / maxHeight) {
					// 更宽，按照宽度限定尺寸
					targetWidth = maxWidth;
					targetHeight = Math.round(maxWidth * (originHeight / originWidth));
				} else {
					targetHeight = maxHeight;
					targetWidth = Math.round(maxHeight * (originWidth / originHeight));
				}
			}

			// canvas对图片进行缩放
			canvas.width = targetWidth;
			canvas.height = targetHeight;
			// 清除画布
			context?.clearRect(0, 0, targetWidth, targetHeight);
			// 图片压缩
			context?.drawImage(image, 0, 0, targetWidth, targetHeight);
			// canvas转为blob并上传
			canvas.toBlob(
				(blob) => {
					if (blob) {
						resolve(new File([blob], file.name, { type: 'image/jpeg' }));
					}
				},
				'image/jpeg',
				quality
			);
		};
	});
}

export function videoCurrentImage(
	video: HTMLVideoElement,
	type = 'network' as 'network' | 'dataurl'
): Promise<string | null> {
	return new Promise((resolve) => {
		const canvas = document.createElement('canvas');
		canvas.width = video.videoWidth;
		canvas.height = video.videoHeight;
		canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height);
		if (type === 'dataurl') {
			return resolve(canvas.toDataURL('image/jpeg', 0.8));
		}
		canvas.toBlob(
			(blob) => {
				if (!blob) {
					return resolve(null);
				}
				void uploadFile(new File([blob], 'cover.jpeg', { type: 'image/jpeg' }))
					.then((result) => resolve(result))
					.catch(() => resolve(null));
			},
			'image/jpeg',
			0.8
		);
	});
}

export function videoCover(video: HTMLVideoElement): Promise<string | null> {
	return new Promise((resolve) => {
		video.currentTime = 0.00001;
		video.onloadeddata = () => {
			void videoCurrentImage(video).then((result) => resolve(result));
		};
	});
}

async function mediaDuration(type: 'video' | 'audio', url: string): Promise<number | false> {
	if (!['video', 'audio'].includes(type)) {
		return Promise.resolve(false);
	}

	return new Promise((resolve) => {
		const media = window.document.createElement(type);
		media.src = url;
		media.onloadedmetadata = () => {
			resolve(media.duration);
		};
		media.onerror = () => {
			resolve(false);
		};
	});
}

export function audioDuration(url: string): Promise<number | false> {
	return mediaDuration('audio', url);
}

export function videoDuration(url: string): Promise<number | false> {
	return mediaDuration('video', url);
}

export function generateSKUs(attributes: Record<string, string[]>) {
	const keys = Object.keys(attributes);
	if (keys.length == 0) {
		return [];
	}

	function combine(template: Record<string, string>, index = 0) {
		if (index >= keys.length) {
			return [template];
		}

		const key = keys[index];
		const options = attributes[key];
		const result: Record<string, string>[] = [];

		for (const value of options) {
			const obj = { ...template, [key]: value };
			const skus = combine(obj, index + 1);
			result.push(...skus);
		}

		return result;
	}

	return combine({});
}

export function formatCNY(money: number | string) {
	return Number(money).toLocaleString('zh-CN', { style: 'currency', currency: 'CNY' });
}
