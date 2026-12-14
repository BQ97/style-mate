import { describe, expect, it } from 'vite-plus/test';
import { validateAdminUploadFile } from '../src/utils/adminUpload';

describe('administrator image upload validation', () => {
	it.each([
		['image.jpg', 'image/jpeg'],
		['image.jpeg', 'image/jpeg'],
		['image.png', 'image/png'],
		['image.webp', 'image/webp'],
	])('accepts the documented image type %s', (name, type) => {
		expect(validateAdminUploadFile({ name, type, size: 1024 })).toBeNull();
	});

	it('accepts the exact 10 MiB server limit', () => {
		expect(
			validateAdminUploadFile({
				name: 'image.png',
				type: 'image/png',
				size: 10 * 1024 * 1024,
			})
		).toBeNull();
	});

	it('rejects an oversized image, an unsupported MIME type, and a mismatched extension', () => {
		expect(
			validateAdminUploadFile({
				name: 'image.png',
				type: 'image/png',
				size: 10 * 1024 * 1024 + 1,
			})
		).toContain('10 MB');
		expect(
			validateAdminUploadFile({ name: 'image.gif', type: 'image/gif', size: 1024 })
		).toContain('JPG、PNG 或 WebP');
		expect(
			validateAdminUploadFile({ name: 'image.png', type: 'image/jpeg', size: 1024 })
		).toContain('JPG、PNG 或 WebP');
	});

	it('applies a lower component-specific limit', () => {
		expect(
			validateAdminUploadFile(
				{ name: 'image.jpg', type: 'image/jpeg', size: 2 * 1024 * 1024 },
				1
			)
		).toContain('1 MB');
	});
});
