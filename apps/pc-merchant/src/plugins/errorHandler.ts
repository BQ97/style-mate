import { type App, nextTick } from 'vue';
import { useReportErr } from '@/hooks/web/useReportErr';

const reportErr = useReportErr();

export function setupErrorHandler(app: App) {
	if (process.env.NODE_ENV === 'production') {
		app.config.errorHandler = (err, vm, info) =>
			nextTick(() =>
				reportErr({ url: window.location, event: 'Vue.errorHandler', err, vm, info })
			);

		window.onerror = (message, source, lineno, colno, error) => {
			console.error(message, source, lineno, colno, error);
			void reportErr({
				url: window.location,
				event: 'Window.onerror',
				message,
				source,
				lineno,
				colno,
				error: {
					cause: (error as Error & { cause?: unknown })?.cause,
					message: error?.message,
					name: error?.name,
					stack: error?.stack,
				},
			});
		};
	}
}
