import { describe, expect, it } from 'vite-plus/test';
import { getSafeDashboardCounts } from '../src/utils/adminDashboard';

describe('admin dashboard overview filtering', () => {
	it('shows only safe, non-negative integer summaries from the API', () => {
		expect(
			getSafeDashboardCounts({
				store_count: 4,
				customer_count: 0,
				photo_count: 11,
				try_on_count: 3,
				ai_cost: 20,
				quality_score: 9,
				unknown: 'not a count',
				nested: { value: 7 },
			})
		).toEqual([
			{ key: 'store_count', value: 4 },
			{ key: 'customer_count', value: 0 },
		]);
	});

	it('does not present malformed keys or unsafe numbers', () => {
		expect(
			getSafeDashboardCounts({
				'customer count': 5,
				negative_count: -1,
				fractional_count: 1.5,
				unsafe_count: Number.MAX_SAFE_INTEGER + 1,
			})
		).toEqual([]);
	});
});
