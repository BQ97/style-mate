import type { EChartsOption } from 'echarts';

import { useTimeoutFn } from '@/hooks/core/useTimeout';
import { useEventListener } from '@/hooks/event/useEventListener';
import { useBreakpoint } from '@/hooks/event/useBreakpoint';

import echarts from '@/utils/lib/echarts';

export function useECharts(
	element: HTMLElement,
	theme: 'light' | 'dark' | 'default' = 'light'
): echartsHooksInterface {
	const chartState: { current: echarts.ECharts | null } = { current: null };
	let resizeFn: Fn = resize;
	const cacheOptions = ref<EChartsOption>({});
	const resizeListenerState: { remove: Fn } = { remove: () => {} };

	resizeFn = useDebounceFn(resize, 200);

	function getOptions() {
		return {
			backgroundColor: 'transparent',
			...cacheOptions.value,
		} as EChartsOption;
	}

	function initCharts() {
		if (!element) {
			return;
		}

		chartState.current = echarts.init(element, theme);
		const { removeEvent } = useEventListener({
			el: window,
			name: 'resize',
			listener: resizeFn,
		});
		resizeListenerState.remove = removeEvent;
		const { widthRef, screenEnum } = useBreakpoint();
		if (widthRef.value <= screenEnum.MD || element.offsetHeight === 0) {
			useTimeoutFn(() => {
				resizeFn();
			}, 30);
		}
	}

	function setOptions(options: EChartsOption, clear = true) {
		cacheOptions.value = options;
		if (element.offsetHeight === 0) {
			useTimeoutFn(() => {
				setOptions(getOptions());
			}, 30);
			return;
		}
		void nextTick(() => {
			useTimeoutFn(() => {
				if (!chartState.current) {
					initCharts();

					if (!chartState.current) return;
				}
				if (clear) {
					chartState.current?.clear();
				}

				chartState.current?.setOption(getOptions());
			}, 30);
		});
	}

	function resize() {
		chartState.current?.resize();
	}

	tryOnUnmounted(() => {
		if (!chartState.current) return;
		resizeListenerState.remove();
		chartState.current.dispose();
		chartState.current = null;
	});

	function getInstance(): echarts.ECharts | null {
		if (!chartState.current) {
			initCharts();
		}
		return chartState.current;
	}

	return {
		setOptions,
		resize,
		echarts,
		getInstance,
	};
}

export interface echartsHooksInterface {
	setOptions: (options: EChartsOption, clear?: boolean) => void;
	resize: () => void;
	echarts: typeof echarts;
	getInstance: () => echarts.ECharts | null;
}
