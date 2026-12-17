import { PaginationInfo } from 'naive-ui';
export interface PaginationProps {
	page?: number;
	pageCount?: number;
	pageSize?: number;
	pageSizes?: number[];
	showSizePicker?: boolean;
	showQuickJumper?: boolean;
	prefix?: (info: PaginationInfo) => ChildNode | string | ChildNode[];
	suffix?: (info: PaginationInfo) => ChildNode | string | ChildNode[];
}
