const getObjectType = (value: unknown) => Object.prototype.toString.call(value);

/**
 * @description: 判断值是否未某个类型
 */
export function is(val: unknown, type: string) {
	return getObjectType(val) === `[object ${type}]`;
}

/**
 * @description:  是否为函数
 */
export function isFunction<T = Function>(val: unknown): val is T {
	return is(val, 'Function') || is(val, 'AsyncFunction');
}

/**
 * @description: 是否已定义
 */
export const isDef = <T = unknown>(val?: T): val is T => {
	return typeof val !== 'undefined';
};

export const isUnDef = <T = unknown>(val?: T): val is T => {
	return !isDef(val);
};
/**
 * @description: 是否为对象
 */
export const isObject = (val: any): val is Record<any, any> => {
	return val !== null && is(val, 'Object');
};

/**
 * @description:  是否为时间
 */
export function isDate(val: unknown): val is Date {
	return is(val, 'Date');
}

/**
 * @description:  是否为数值
 */
export function isNumber(val: unknown): val is number {
	return is(val, 'Number');
}

export function isNumeric(value) {
	return !isNaN(parseFloat(value)) && isFinite(value);
}

/**
 * @description:  是否为AsyncFunction
 */
export function isAsyncFunction<T = any>(val: unknown): val is () => Promise<T> {
	return is(val, 'AsyncFunction');
}
/**
 * @description:  是否为promise
 */
export function isPromise<T = any>(val: unknown): val is Promise<T> {
	return is(val, 'Promise') && isObject(val) && isFunction(val.then) && isFunction(val.catch);
}

/**
 * @description:  是否为字符串
 */
export function isString(val: unknown): val is string {
	return is(val, 'String');
}

/**
 * @description:  是否为boolean类型
 */
export function isBoolean(val: unknown): val is boolean {
	return is(val, 'Boolean');
}

/**
 * @description:  是否为数组
 */
export function isArray(val: any): val is Array<any> {
	return val && Array.isArray(val);
}

export function isSymbol(value: any) {
	return is(value, 'Symbol');
}

/**
 * @description: 是否客户端
 */
export const isClient = () => {
	return typeof window !== 'undefined';
};

/**
 * @description: 是否为浏览器
 */
export const isWindow = (val: any): val is Window => {
	return typeof window !== 'undefined' && is(val, 'Window');
};

export const isElement = (val: unknown): val is Element => {
	return isObject(val) && !!val.tagName;
};

export const isServer = typeof window === 'undefined';

// 是否为图片节点
export function isImageDom(o: Element) {
	return o && ['IMAGE', 'IMG'].includes(o.tagName);
}

export function isNull(val: unknown): val is null {
	return val === null;
}

export function isNullAndUnDef(val: unknown): val is null | undefined {
	return isUnDef(val) && isNull(val);
}

export function isNullOrUnDef(val: unknown): val is null | undefined {
	return isUnDef(val) || isNull(val);
}

export function isIdCard(idCard: string) {
	if (isNullOrUnDef(idCard)) return false;
	return /^[1-9]\d{5}(18|19|([23]\d))\d{2}((0[1-9])|(10|11|12))(([0-2][1-9])|10|20|30|31)\d{3}[0-9Xx]$/.test(
		idCard
	);
}

export function isMobile(mobile: string) {
	if (isNullOrUnDef(mobile)) return false;
	return /^1[3-9][\d]{9}$/.test(mobile);
}

export function isUrl(url: string) {
	if (isNullOrUnDef(url)) return false;
	return /^(?:http(s)?:\/\/)?[\w.-]+(?:\.[\w.-]+)+[\w\-._~:/?#[\]@!$&'()*+,;=.]+$/.test(url);
}

export function isMiniappLink(link: string): boolean {
	if (isNullOrUnDef(link)) return false;
	return /^(?:\/)?pages\/(?:\w+(?:\/)?)*$/.test(link.trim());
}

export function isEmail(email: string) {
	if (isNullOrUnDef(email)) return false;
	return /^[a-zA-Z0-9_-]+@[a-zA-Z0-9_-]+(\.[a-zA-Z0-9_-]+)+$/.test(email);
}

export function isComponent(value: any) {
	if (!isObject(value)) {
		return false;
	}

	if (isRef(value)) {
		return isComponent(unref(value));
	}

	if (typeof value.render === 'function' || typeof value.setup === 'function') {
		return true;
	}

	return false;
}

/**
 * @description: 判断url是否为图片url
 */
export function isImageUrl(url: string) {
	const rPicMime = /\.(?:jpg|jpeg|png|gif|svg|bmp|webp|tiff|tif|heic|heif)$/i;
	return typeof url === 'string' && (rPicMime.test(url) || url.indexOf('data:image') === 0);
}
/**
 * @description: 判断url是否为视频url
 */
export function isVideoUrl(url: string) {
	const rVideoMime =
		/\.(avi|mp4|mov|wmv|flv|mkv|mpeg|mpg|3gp|webm|swf|rmvb|vob|ts|mts|m2ts|divx|asf|ogv|f4v)$/i;
	return typeof url === 'string' && (rVideoMime.test(url) || url.indexOf('data:video') === 0);
}
