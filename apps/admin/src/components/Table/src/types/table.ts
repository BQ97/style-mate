import type { PaginationProps } from 'naive-ui';
import type {
	TableBaseColumn,
	InternalRowData,
	Expandable,
	RenderExpand,
} from 'naive-ui/lib/data-table/src/interface';
import type { ComponentType } from './componentType';

export type BasicColumn<T = InternalRowData> = Omit<TableBaseColumn<T>, 'type'> & {
	type?: 'expand' | 'selection';
	renderExpand?: RenderExpand<T>;
	expandable?: Expandable<T>;
	//编辑表格
	edit?: boolean;
	editRow?: boolean;
	editable?: boolean;
	editComponent?: ComponentType;
	editComponentProps?: Recordable;
	editRule?: boolean | ((text: string, record: Recordable) => Promise<string>);
	editValueMap?: (value: any) => string;
	onEditRow?: () => void;
	// 权限编码控制是否显示
	auth?: string[];
	// 业务控制是否显示
	ifShow?: boolean | ((column: BasicColumn<T>) => boolean);
	// 控制是否支持拖拽，默认支持
	draggable?: boolean;
};

export interface TableActionType {
	reload: (opt?: Recordable) => Promise<void>;
	emit?: any;
	getColumns: () => BasicColumn[];
	setColumns: (columns: BasicColumn[] | string[]) => void;
	setLoading: (loading: boolean) => void;
	setProps: (props: Partial<BasicTableProps>) => void;
	getPageColumns: ComputedRef<BasicColumn[]>;
	getCacheColumns: (isKey?: boolean) => any[];
	setCacheColumnsField: (key: string | undefined, value: Partial<BasicColumn>) => void;
}

export interface BasicTableProps {
	title?: string;
	titleTooltip?: string;
	dataSource: Recordable[];
	columns: BasicColumn[];
	request?: (params?: Recordable) => Promise<Recordable>;
	pagination: PaginationProps | false;
	showPagination?: boolean;
	actionColumn: BasicColumn;
	canResize: boolean;
	resizeHeightOffset: number;
	immediate: boolean;
	loading: boolean;
	rowKey?: string | ((record: Recordable) => string);
	maxHeight?: number;
}
