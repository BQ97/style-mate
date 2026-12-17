import type { ComputedRef, Ref } from 'vue';
import { BasicColumn } from '@/components/Table';

export type DynamicProps<T> = {
	[P in keyof T]: Ref<T[P]> | T[P] | ComputedRef<T[P]>;
};

export interface ITableActions<T = any> {
	columns: Array<BasicColumn<T>>;
	actionColumn?: BasicColumn<T>;
	reloadTable: () => void;
	loadDataTable: (page: { current_page: number; per_page: number }) => Promise<TPageResult<T>>;
}
