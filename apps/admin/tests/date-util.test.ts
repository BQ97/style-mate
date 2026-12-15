import { describe, expect, it } from 'vite-plus/test';
import { formatNullableDateTime } from '../src/utils/dateUtil';

describe('nullable date formatting', () => {
	it('formats ISO timestamps with year, month, day, hours, minutes and seconds', () => {
		expect(formatNullableDateTime('2026-12-15T11:29:48')).toBe(
			'2026-12-15 11:29:48'
		);
	});

	it('shows a dash for missing timestamps', () => {
		expect(formatNullableDateTime(null)).toBe('—');
		expect(formatNullableDateTime(undefined)).toBe('—');
	});

	it('shows a dash for invalid timestamps', () => {
		expect(formatNullableDateTime('not-a-date')).toBe('—');
	});
});
