import { isFunction } from '@/utils/is';

export function useTimeoutFn(handle: Fn<any>, wait: number, native = false) {
	if (!isFunction(handle)) {
		throw new Error('handle is not Function!');
	}

	const { readyRef, stop, start } = useTimeoutRef(wait);
	if (native) {
		handle();
	} else {
		watch(
			readyRef,
			(maturity) => {
				if (maturity) {
					handle();
				}
			},
			{ immediate: false }
		);
	}
	return { readyRef, stop, start };
}

export function useTimeoutRef(wait: number) {
	const readyRef = ref(false);

	let timer: TimeoutHandle;

	function stop(): void {
		readyRef.value = false;
		if (timer) {
			window.clearTimeout(timer);
		}
	}

	function start(): void {
		stop();
		timer = setTimeout(() => {
			readyRef.value = true;
		}, wait);
	}

	start();

	tryOnUnmounted(stop);

	return { readyRef, stop, start };
}
