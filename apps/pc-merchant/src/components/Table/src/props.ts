import { propTypes } from '@/utils/propTypes';
import type { BasicColumn } from './types/table';
import { dataTableProps } from 'naive-ui';

export const basicProps = {
	...dataTableProps, // 这里继承原 UI 组件的 props
	title: {
		type: String,
		default: null,
	},
	titleTooltip: {
		type: String,
		default: null,
	},
	size: {
		type: String,
		default: 'medium',
	},
	dataSource: {
		type: [Object],
		default: () => [],
	},
	columns: {
		type: [Array] as PropType<BasicColumn<any>[]>,
		default: () => [],
		required: true,
	},
	request: {
		type: Function as PropType<(...arg: any[]) => Promise<any>>,
		default: null,
	},
	rowKey: {
		type: [String, Function] as PropType<string | ((record: Recordable) => string)>,
		default: undefined,
	},
	pagination: {
		type: [Object, Boolean],
		default: () => {},
	},
	actionColumn: {
		type: Object as PropType<BasicColumn<any>>,
		default: null,
	},
	canResize: propTypes.bool.def(true),
	resizeHeightOffset: propTypes.number.def(0),
	immediate: propTypes.bool.def(true),
};
