export function normalizeAiTaskImageUrl(source: string, pageOrigin: string): string {
	try {
		const image = new URL(source);
		const page = new URL(pageOrigin);
		const localHosts = ['localhost', '127.0.0.1'];
		if (
			localHosts.includes(image.hostname) &&
			localHosts.includes(page.hostname) &&
			image.origin !== page.origin &&
			image.pathname.startsWith('/storage/')
		) {
			return `${image.pathname}${image.search}${image.hash}`;
		}
	} catch {
		// Relative image references do not need an origin change.
	}

	return source;
}
