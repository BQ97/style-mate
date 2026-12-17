import { PiniaPluginContext } from 'pinia';
import { createStorage } from '@/utils/Storage';

export function piniaPlugin(context: PiniaPluginContext) {
	const PINIA_STORAGE_KEY = `PINIA-STORAGE-`;

	const storage = createStorage({ prefixKey: PINIA_STORAGE_KEY });

	window.addEventListener('beforeunload', () =>
		storage.set(context.store.$id, context.store.$state)
	);

	window.addEventListener('load', () => {
		if (storage.get(context.store.$id)) {
			context.store.$patch(context.store.$state);
		}
	});
}
