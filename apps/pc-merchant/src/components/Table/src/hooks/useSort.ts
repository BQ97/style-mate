import { DataTableSortState } from 'naive-ui';

export function useSort() {
	const sortStatesRef = ref<DataTableSortState[]>([]);
	const sortKeyMapOrderRef = computed(() =>
		sortStatesRef.value.reduce((result, { columnKey, order }) => {
			result[columnKey] = order;
			return result;
		}, {})
	);

	async function onUpdateSorter(sorters: DataTableSortState) {
		sortStatesRef.value = [sorters];
	}

	return { sortKeyMapOrderRef, onUpdateSorter };
}
