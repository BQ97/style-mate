import { describe, expect, it } from 'vite-plus/test';
import { validateViteEnv } from '../vite-env';

describe('Vite environment validation', () => {
	it.each([undefined, true, false])('explains a missing or invalid public path: %j', (value) => {
		expect(() => validateViteEnv({ VITE_PUBLIC_PATH: value })).toThrow(
			'Missing or invalid VITE_PUBLIC_PATH. Set it in apps/admin/.env'
		);
	});

	it.each(['./', '/admin', '/admin/', ''])('accepts public path %j', (publicPath) => {
		expect(() => validateViteEnv({ VITE_PUBLIC_PATH: publicPath })).not.toThrow();
	});
});
