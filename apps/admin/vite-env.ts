export function validateViteEnv(env: { VITE_PUBLIC_PATH?: unknown }): void {
	if (typeof env.VITE_PUBLIC_PATH !== 'string') {
		throw new Error(
			'Missing or invalid VITE_PUBLIC_PATH. Set it in apps/admin/.env (for example, VITE_PUBLIC_PATH=./) before starting Vite.'
		);
	}
}
