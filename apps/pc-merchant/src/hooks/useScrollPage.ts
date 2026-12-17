import { isReachBottom } from '@/utils/domUtils';

export function useScrollPage({
	requestApi,
	loadedCallBack,
	cursor = false,
}: {
	requestApi: (params: { current_page: number; per_page: number }) => Promise<{
		current_page: number;
		per_page: number;
		last_page: number;
		total: number;
		data: any[];
		has_more: boolean;
		cursor: number;
	}>;
	loadedCallBack?: (data: any[]) => any[];
	cursor?: boolean;
}) {
	const pageParams = ref({
		current_page: cursor ? 0 : 1,
		per_page: 100,
	});

	const next = ref(0);

	const loadState = ref({
		loading: false,
		loadComplete: false,
	});

	const config = ref({
		options: [] as any[],
	});

	async function loadOptions() {
		if (loadState.value.loading || loadState.value.loadComplete) {
			return true;
		}
		loadState.value.loading = true;
		const data = await requestApi(pageParams.value);
		loadState.value.loading = false;
		if (data) {
			if (cursor) {
				if (data.has_more === false) {
					loadState.value.loadComplete = true;
				} else {
					next.value = data.cursor;
				}

				if (loadedCallBack) {
					data.data = loadedCallBack(data.data);
				}

				config.value.options =
					pageParams.value.current_page === 0
						? data.data
						: config.value.options.concat(data.data);
			} else {
				if (data.last_page == 0 || data.last_page == pageParams.value.current_page) {
					loadState.value.loadComplete = true;
				} else {
					next.value += 1;
				}

				if (loadedCallBack) {
					data.data = loadedCallBack(data.data);
				}

				config.value.options =
					pageParams.value.current_page === 1
						? data.data
						: config.value.options.concat(data.data);
			}
		}
	}

	function onScroll(e: Event) {
		if (isReachBottom(e)) {
			if (loadState.value.loading || loadState.value.loadComplete) {
				return;
			}

			pageParams.value.current_page = next.value;
			void loadOptions();
		}
	}

	function initOptions() {
		next.value = 0;
		loadState.value.loadComplete = false;
		pageParams.value.current_page = 1;
		pageParams.value.per_page = 100;
		config.value.options = [];
		void loadOptions();
	}

	return { config, loadState: readonly(loadState), onScroll, initOptions };
}
