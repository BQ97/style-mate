function useResetRefFn<T>(cb: () => T) {
	const state = ref(cb());
	const reset = () => (state.value = cb());
	return [state, reset] as const;
}

function defaultClone<T>(value: T) {
	if (value === null || typeof value !== 'object') return value;
	return JSON.parse(JSON.stringify(value));
}

function useResetRef<T>(value: T, clone = defaultClone) {
	const initialValue = clone(value);
	const state = ref(value);
	const reset = () => (state.value = clone(initialValue));
	return [state, reset] as const;
}

export { useResetRef, useResetRefFn };
