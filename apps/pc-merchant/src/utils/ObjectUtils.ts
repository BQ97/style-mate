export function* IteratePrimaryDataField(obj) {
	for (const key of Object.keys(obj)) {
		if (typeof obj[key] === 'object') {
			yield* IteratePrimaryDataField(obj[key]);
		} else {
			yield [key, obj[key]];
		}
	}
}
