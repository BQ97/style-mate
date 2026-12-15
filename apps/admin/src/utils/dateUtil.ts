import {
	format,
	formatDuration as _formatDuration,
	intervalToDuration,
	isValid,
	parseISO,
	type Interval,
} from 'date-fns';
import { zhCN } from 'date-fns/locale';

const DATE_TIME_FORMAT = 'yyyy-MM-dd HH:mm';
const DATE_FORMAT = 'yyyy-MM-dd';

export function formatToDateTime(date: Date | number, formatStr = DATE_TIME_FORMAT): string {
	return format(date, formatStr);
}

export function formatToDate(date: Date | number, formatStr = DATE_FORMAT): string {
	return format(date, formatStr);
}

export function formatNullableDateTime(
	value: string | null | undefined,
	formatStr = 'yyyy-MM-dd HH:mm:ss'
): string {
	if (!value) return '—';
	const date = parseISO(value);
	return isValid(date) ? formatToDateTime(date, formatStr) : '—';
}

export function formatDateFromTimeStamp(timestamp: number, F: string = 'yyyy-MM-dd HH:mm') {
	return format(timestamp * 1000, F);
}

export function formatDuration(start: Interval['start'], end: Interval['end']): string {
	return _formatDuration(intervalToDuration({ start, end }), { locale: zhCN }) || '0 秒';
}

export function formatDurationFromNow(start: Interval['start']): string {
	return formatDuration(start, Date.now());
}

export function formatDurationFromSeconds(seconds: number): string {
	return formatDurationFromNow(Date.now() - seconds * 1000);
}
