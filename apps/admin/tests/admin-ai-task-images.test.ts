import { describe, expect, it } from 'vite-plus/test';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { normalizeAiTaskImageUrl } from '../src/utils/adminAiTaskImageUrl';

function getVueFiles(directory: string): string[] {
	return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
		const path = join(directory, entry.name);
		if (entry.isDirectory()) return getVueFiles(path);
		return entry.isFile() && entry.name.endsWith('.vue') ? [path] : [];
	});
}

describe('AI task image URLs', () => {
	it('keeps subject analysis details in compact tags and a compact image', () => {
		const source = readFileSync(
			join(
				import.meta.dirname,
				'../src/views/operations/ai-tasks/components/SubjectAnalysisDetail.vue'
			),
			'utf8'
		);

		expect(source).not.toContain('NDescriptions');
		expect(source).toContain('NTag');
		expect(source).toContain(':width="64"');
		expect(source).toContain('class="size-[64px] rounded"');
	});

	it('labels original source assets separately in visual task details', () => {
		const tryOn = readFileSync(
			join(
				import.meta.dirname,
				'../src/views/operations/ai-tasks/components/TryOnDetail.vue'
			),
			'utf8'
		);
		const outfit = readFileSync(
			join(
				import.meta.dirname,
				'../src/views/operations/ai-tasks/components/OutfitDetail.vue'
			),
			'utf8'
		);

		expect(tryOn).toContain('来源素材（原始上传）');
		expect(outfit).toContain('来源素材（原始上传）');
		expect(outfit).toContain('纯文字方案');
	});

	it('renders outfit operation values as Chinese labels', () => {
		const source = readFileSync(
			join(import.meta.dirname, '../src/views/operations/ai-tasks/index.vue'),
			'utf8'
		);

		expect(source).toContain("plan: '穿搭方案'");
		expect(source).toContain("mannequin_render: '假人展示图'");
		expect(source).toContain("operationLabels[row.operation]");
	});

	it('adds matching Tailwind size classes to fixed-size n-image components', () => {
		const missingSizeClasses: string[] = [];

		for (const file of getVueFiles(join(import.meta.dirname, '../src'))) {
			const source = readFileSync(file, 'utf8');
			const imagePattern = /<(?:n-image|NImage)\b([\s\S]*?)(?:\/?>)/gi;

			for (const match of source.matchAll(imagePattern)) {
				const width = match[1].match(/:width=["']([^"']+)["']/)?.[1];
				const height = match[1].match(/:height=["']([^"']+)["']/)?.[1];
				if (!width || !height) continue;

				const classes = match[1].match(/class=["']([^"']*)["']/)?.[1] ?? '';
				const expected =
					width === height
						? `size-[${width}px]`
						: `width-[${width}px] height-[${height}px]`;

				if (!classes.includes(expected)) {
					missingSizeClasses.push(file);
				}
			}
		}

		expect(missingSizeClasses).toEqual([]);
	});

	it('routes local storage URLs through the current development origin', () => {
		expect(
			normalizeAiTaskImageUrl(
				'http://localhost:8000/storage/kz/13.jpg?size=small',
				'http://localhost:8023'
			)
		).toBe('/storage/kz/13.jpg?size=small');
		expect(
			normalizeAiTaskImageUrl(
				'http://127.0.0.1:8000/storage/kz/13.jpg',
				'http://localhost:8023'
			)
		).toBe('/storage/kz/13.jpg');
	});

	it('keeps external, same-origin, and non-storage URLs unchanged', () => {
		const pageOrigin = 'http://localhost:8023';
		for (const url of [
			'https://cdn.example.com/storage/kz/13.jpg',
			'http://localhost:8023/storage/kz/13.jpg',
			'http://localhost:8000/uploads/kz/13.jpg',
			'/storage/kz/13.jpg',
			'garments/13.jpg',
		]) {
			expect(normalizeAiTaskImageUrl(url, pageOrigin)).toBe(url);
		}
	});
});
