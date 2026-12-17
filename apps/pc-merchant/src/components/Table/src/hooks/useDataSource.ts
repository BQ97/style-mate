import type { BasicTableProps } from '../types/table';
import type { PaginationProps } from '../types/pagination';
import { isBoolean } from '@/utils/is';
import { APISETTING } from '../const';

export function useDataSource(
	propsRef: ComputedRef<BasicTableProps>,
	{ getPaginationInfo, setPagination, setLoading, tableData },
	emit
) {
	const dataSourceRef = ref<Recordable[]>([]);

	watchEffect(() => {
		tableData.value = unref(dataSourceRef);
	});

	watch(
		() => unref(propsRef).dataSource,
		() => {
			const { dataSource }: any = unref(propsRef);
			if (dataSource) {
				dataSourceRef.value = dataSource;
			}
		},
		{
			immediate: true,
		}
	);

	const getRowKey = computed(() => {
		const { rowKey }: any = unref(propsRef);
		return rowKey
			? rowKey
			: () => {
					return 'key';
				};
	});

	const getDataSourceRef = computed(() => {
		const dataSource = unref(dataSourceRef);
		if (!dataSource || dataSource.length === 0) {
			return unref(dataSourceRef);
		}
		return unref(dataSourceRef);
	});

	async function fetch(opt?) {
		try {
			setLoading(true);
			const { request, pagination }: any = unref(propsRef);
			if (!request) return;
			//组装分页信息
			const pageField = APISETTING.pageField;
			const sizeField = APISETTING.sizeField;
			const listField = APISETTING.listField;
			const countField = APISETTING.countField;

			let pageParams = {};
			const { page = 1, pageSize = 10 } = unref(getPaginationInfo) as PaginationProps;

			if ((isBoolean(pagination) && !pagination) || isBoolean(getPaginationInfo)) {
				pageParams = {};
			} else {
				pageParams[pageField] = (opt && opt[pageField]) || page;
				pageParams[sizeField] = pageSize;
			}

			const params = {
				...pageParams,
			};
			const res = await request(params);

			const currentPage = pageParams[pageField] || 1;
			const itemCount = res ? res[countField] : 0;
			const resultTotal = Math.ceil(itemCount / pageSize);

			// 如果数据异常，需获取正确的页码再次执行
			if (resultTotal) {
				if (page > resultTotal) {
					setPagination({
						page: resultTotal,
					});
					await fetch(opt);
				}
			}
			const resultInfo = res ? res[listField] : [];
			dataSourceRef.value = resultInfo;
			setPagination({
				page: currentPage,
				itemCount,
				pageCount: resultTotal,
			});
			if (opt && opt[pageField]) {
				setPagination({
					page: opt[pageField] || 1,
				});
			}
			emit('fetch-success', {
				items: unref(resultInfo),
				resultTotal,
			});
		} catch (error) {
			console.error(error);
			emit('fetch-error', error);
			dataSourceRef.value = [];
			// setPagination({
			//   pageCount: 0,
			// });
		} finally {
			setLoading(false);
		}
	}

	onMounted(() => {
		if (propsRef.value.immediate) {
			setTimeout(() => {
				void fetch();
			}, 16);
		}
	});

	function setTableData(values) {
		dataSourceRef.value = values;
	}

	function getDataSource(): any[] {
		return getDataSourceRef.value;
	}

	async function reload(opt?) {
		await fetch(opt);
	}

	return {
		fetch,
		getRowKey,
		getDataSourceRef,
		getDataSource,
		setTableData,
		reload,
	};
}
