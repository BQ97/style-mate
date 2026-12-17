import type { UserConfig, ConfigEnv } from 'vite-plus';
import { loadEnv } from 'vite-plus';
import { resolve } from 'path';
import { wrapperEnv } from './build/utils';
import { createVitePlugins } from './build/vite/plugin';
import { OUTPUT_DIR } from './build/constant';
import { createProxy } from './build/vite/proxy';
import pkg from './package.json';
import { format } from 'date-fns';
const { dependencies, devDependencies, name, version } = pkg;

const __APP_INFO__ = {
	pkg: { dependencies, devDependencies, name, version },
	lastBuildTime: format(new Date(), 'yyyy-MM-dd HH:mm:ss'),
};

function pathResolve(dir: string) {
	return resolve(process.cwd(), '.', dir);
}

export default ({ command, mode }: ConfigEnv): UserConfig => {
	const root = process.cwd();
	const env = loadEnv(mode, root);
	const viteEnv = wrapperEnv(env);
	const { VITE_PUBLIC_PATH, VITE_PORT, VITE_PROXY } = viteEnv;
	const isBuild = command === 'build';
	return {
		base: VITE_PUBLIC_PATH,
		resolve: {
			alias: [
				{
					find: /\/#\//,
					replacement: pathResolve('types') + '/',
				},
				{
					find: '@',
					replacement: pathResolve('src') + '/',
				},
			],
			dedupe: ['vue'],
		},
		plugins: createVitePlugins(viteEnv, isBuild),
		define: {
			__APP_INFO__: JSON.stringify(__APP_INFO__),
			__VUE_PROD_HYDRATION_MISMATCH_DETAILS__: true,
		},
		server: {
			host: true,
			port: VITE_PORT,
			proxy: createProxy(VITE_PROXY),
			sourcemapIgnoreList: (sourcePath) => sourcePath.includes('pdf.worker'),
		},
		optimizeDeps: {
			include: [],
			exclude: ['vue-demi'],
		},
		lint: {
			plugins: ['oxc', 'typescript', 'unicorn', 'react', 'vue'],
			categories: {
				correctness: 'warn',
			},
			env: {
				builtin: true,
			},
			ignorePatterns: [
				'**/dist/**',
				'**/dist-ssr/**',
				'**/coverage/**',
				'.vscode/**',
				'**/public/**',
				'**/src/assets/pdf.worker.js',
				'**/node_modules/**',
				'components.d.ts',
				'auto-imports.d.ts',
			],
			rules: {
				'vue/no-arrow-functions-in-watch': 'error',
				'vue/no-computed-properties-in-data': 'error',
				'vue/no-deprecated-data-object-declaration': 'error',
				'vue/no-deprecated-delete-set': 'error',
				'vue/no-deprecated-destroyed-lifecycle': 'error',
				'vue/no-deprecated-events-api': 'error',
				'vue/no-deprecated-model-definition': 'error',
				'vue/no-deprecated-props-default-this': 'error',
				'vue/no-deprecated-vue-config-keycodes': 'error',
				'vue/no-export-in-script-setup': 'error',
				'vue/no-expose-after-await': 'error',
				'vue/no-lifecycle-after-await': 'error',
				'vue/no-shared-component-data': 'error',
				'vue/no-watch-after-await': 'error',
				'vue/prefer-import-from-vue': 'error',
				'vue/require-render-return': 'error',
				'vue/require-slots-as-functions': 'error',
				'vue/return-in-computed-property': 'error',
				'vue/return-in-emits-validator': 'error',
				'vue/valid-define-emits': 'error',
				'vue/valid-define-options': 'error',
				'vue/valid-define-props': 'error',
				'vue/valid-next-tick': 'error',
				'no-array-constructor': 'error',
				'no-unused-expressions': 'allow',
				'no-unused-vars': 'error',
				'no-useless-escape': 'allow',
				'no-extra-boolean-cast': 'allow',
				'typescript/ban-ts-comment': 'allow',
				'typescript/no-duplicate-enum-values': 'allow',
				'typescript/no-empty-object-type': 'error',
				'typescript/no-explicit-any': 'allow',
				'typescript/no-extra-non-null-assertion': 'error',
				'typescript/no-misused-new': 'error',
				'typescript/no-namespace': 'error',
				'typescript/no-non-null-asserted-optional-chain': 'error',
				'typescript/no-require-imports': 'error',
				'typescript/no-this-alias': 'error',
				'typescript/no-unnecessary-type-constraint': 'error',
				'typescript/no-unsafe-declaration-merging': 'error',
				'typescript/no-unsafe-function-type': 'allow',
				'typescript/no-wrapper-object-types': 'error',
				'typescript/prefer-as-const': 'error',
				'typescript/prefer-namespace-keyword': 'error',
				'typescript/triple-slash-reference': 'error',
				'typescript/no-for-in-array': 'allow',
				'vite-plus/prefer-vite-plus-imports': 'error',
			},
			overrides: [
				{
					files: ['**/*.ts', '**/*.tsx', '**/*.mts', '**/*.cts', '**/*.vue'],
					rules: {
						'constructor-super': 'off',
						'getter-return': 'off',
						'no-class-assign': 'off',
						'no-const-assign': 'off',
						'no-dupe-class-members': 'off',
						'no-dupe-keys': 'off',
						'no-func-assign': 'off',
						'no-import-assign': 'off',
						'no-new-native-nonconstructor': 'off',
						'no-obj-calls': 'off',
						'no-redeclare': 'off',
						'no-setter-return': 'off',
						'no-this-before-super': 'off',
						'no-undef': 'off',
						'no-unreachable': 'off',
						'no-unsafe-negation': 'off',
						'no-var': 'error',
						'no-with': 'off',
						'prefer-const': 'error',
						'prefer-rest-params': 'error',
						'prefer-spread': 'error',
					},
				},
			],
			options: {
				typeAware: true,
				typeCheck: true,
			},
			jsPlugins: [
				{
					name: 'vite-plus',
					specifier: 'vite-plus/oxlint-plugin',
				},
			],
		},
		fmt: {
			semi: true,
			singleQuote: true,
			printWidth: 100,
			tabWidth: 4,
			useTabs: true,
			trailingComma: 'es5',
			bracketSpacing: true,
			htmlWhitespaceSensitivity: 'ignore',
			eslintIntegration: true,
			vueIndentScriptAndStyle: false,
			quoteProps: 'as-needed',
			jsxBracketSameLine: false,
			jsxSingleQuote: false,
			arrowParens: 'always',
			insertPragma: false,
			requirePragma: false,
			proseWrap: 'never',
			endOfLine: 'lf',
			rangeStart: 0,
			ignorePatterns: ['node_modules/**', 'dist/**', 'public/**'],
		},
		build: {
			target: 'es2015',
			cssTarget: 'chrome61',
			outDir: OUTPUT_DIR,
			rollupOptions: {
				output: {
					manualChunks: (id) => {
						if (id.includes('node_modules')) {
							if (id.includes('wangeditor')) {
								return 'wangeditor';
							}
							if (id.includes('naive-ui@')) {
								return 'naive-ui';
							}
							if (id.includes('pdfjs-dist')) {
								return 'pdfjs-dist';
							}
							return 'vendor';
						}
					},
				},
			},
			reportCompressedSize: false,
			chunkSizeWarningLimit: 2000,
		},
	};
};
