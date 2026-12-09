/// <reference types="vite-plus/client" />

declare module '*.vue' {
	import type { DefineComponent } from 'vue';
	const component: DefineComponent<Record<string, never>, Record<string, never>, unknown>;
	export default component;
}

declare module '*.css' {
	const css: string;
	export default css;
}

declare module '*.less' {
	const less: string;
	export default less;
}

declare module '*.scss' {
	const scss: string;
	export default scss;
}
