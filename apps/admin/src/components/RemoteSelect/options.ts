export type RemoteOption = Record<string, unknown>;

export function mergeSelectedOptions(
	apiOptions: RemoteOption[],
	initialOptions: RemoteOption[],
	selectedValues: unknown[],
	valueField: string
): RemoteOption[] {
	const selectedInitialOptions = initialOptions
		.filter((option) => selectedValues.includes(option[valueField]))
		.map((option) => ({ ...option }));

	return [
		...selectedInitialOptions,
		...apiOptions.filter(
			(option) =>
				!selectedInitialOptions.some(
					(initialOption) => initialOption[valueField] === option[valueField]
				)
		),
	];
}
