export interface DashboardCount {
	key: string;
	value: number;
}

const NON_DISPLAYABLE_COUNT_KEY =
	/(personal|private|wardrobe|photo|image|prompt|try.?on|cost|quality|payment|refund|revenue|price)/i;

export function getSafeDashboardCounts(value: Record<string, unknown>): DashboardCount[] {
	return Object.entries(value)
		.filter(
			([key, count]) =>
				/^[a-zA-Z][a-zA-Z0-9_]*$/.test(key) &&
				!NON_DISPLAYABLE_COUNT_KEY.test(key) &&
				typeof count === 'number' &&
				Number.isSafeInteger(count) &&
				count >= 0
		)
		.map(([key, count]) => ({ key, value: count as number }));
}
