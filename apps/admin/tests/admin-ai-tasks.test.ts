import { describe, expect, it } from 'vite-plus/test';
import {
	buildAiTaskPageParams,
	formatAiTaskCreatorAndStore,
	formatAiTaskCreatedAt,
	getAiTaskDurationTone,
	formatOutputTps,
	formatSecondsMs,
	formatTokenCount,
	formatTokenSummary,
	getAiModelCallRequestImages,
	getGarmentAttributeEntries,
	getProcessedAttachmentDisplay,
	isValidAiTaskId,
	projectSafeAiConfig,
	projectSafeAiTask,
	projectSafeAiTaskDetail,
	projectSafeAiTaskRows,
	sanitizeAiTaskFilters,
} from '../src/utils/adminAiTasks';

describe('admin AI task safe projections and filters', () => {
	it('formats task timestamps, tokens, durations and TPS for the list', () => {
		expect(formatAiTaskCreatedAt('2026-12-14T10:56:45Z')).toBe('2026-12-14 18:56:45');
		expect(formatTokenCount(115100)).toBe('115.1K');
		expect(formatTokenCount(null)).toBe('-');
		expect(formatTokenSummary(115100, 50)).toEqual({
			input: '输入 115.1K',
			output: '输出 50',
		});
		expect(formatSecondsMs(1234)).toBe('1.23');
		expect(formatOutputTps(500, 2000)).toBe('250.0');
		expect(formatOutputTps(null, 2000)).toBe('-');
		expect(formatAiTaskCreatorAndStore('王子奂', '测试门店')).toBe('王子奂 / 测试门店');
		expect(getAiTaskDurationTone(9999)).toBe('normal');
		expect(getAiTaskDurationTone(10000)).toBe('warning');
		expect(getAiTaskDurationTone(20000)).toBe('danger');
		expect(getAiTaskDurationTone(null)).toBeNull();
	});

	it('builds compact Chinese garment attribute entries without exposing label keys', () => {
		expect(
			getGarmentAttributeEntries({
				category: 'tops',
				category_label: '上装',
				color: 'navy',
				color_label: '藏青',
				seasons: ['spring', 'summer'],
				seasons_labels: ['春季', '夏季'],
				brand: '示例品牌',
				category_label_extra: 'hidden',
			})
		).toEqual([
			{ key: 'category', label: '类别', value: '上装' },
			{ key: 'color', label: '主色', value: '藏青' },
			{ key: 'seasons', label: '季节', value: '春季、夏季' },
			{ key: 'brand', label: '品牌', value: '示例品牌' },
		]);
	});

	it('accepts only documented filter fields, valid enums, positive IDs, and real dates', () => {
		expect(
			sanitizeAiTaskFilters({
				store_id: '3',
				status: 'failed',
				task_type: 'outfit',
				operation: 'mannequin_render',
				created_by_employee_id: 8,
				created_by_customer_id: '12',
				created_range: ['2024-02-29', '2024-03-01'],
				prompt: 'private prompt',
				unknown: { secret: true },
			})
		).toEqual({
			store_id: 3,
			status: 'failed',
			task_type: 'outfit',
			operation: 'mannequin_render',
			created_by_employee_id: 8,
			created_by_customer_id: 12,
			created_from: '2024-02-29',
			created_to: '2024-03-01',
		});
	});

	it('drops invalid filter values and constrains pagination to the documented range', () => {
		expect(
			sanitizeAiTaskFilters({
				store_id: -1,
				status: 'cancelled',
				task_type: 'unlisted',
				operation: 'unknown',
				created_by_employee_id: '1.5',
				created_by_customer_id: Number.MAX_SAFE_INTEGER + 1,
				created_range: ['2023-02-29', '2023-03-01'],
			})
		).toEqual({});

		expect(
			sanitizeAiTaskFilters({ created_range: ['2026-10-12', 'invalid-date'] })
		).toEqual({});
		expect(
			sanitizeAiTaskFilters({
				created_range: [
					new Date(2026, 9, 12).getTime(),
					new Date(2026, 9, 14).getTime(),
				],
			})
		).toEqual({ created_from: '2026-10-12', created_to: '2026-10-14' });

		expect(
			buildAiTaskPageParams(
				{ current_page: 2, per_page: 101 },
				{ status: 'processing' }
			)
		).toEqual({ status: 'processing', current_page: 2, per_page: 10 });
	});

	it('projects only validated safe task metadata from list and detail payloads', () => {
		const unsafeTask = {
			status: 'succeeded',
			task_type: 'try_on',
			operation: 'try_on',
			store_id: '4',
			created_from: '2026-12-13',
			prompt: 'private prompt',
			input: { wardrobe: 'private wardrobe', photo: 'private photo' },
			result: { image_ref: 'private image reference' },
			secret: 'not for display',
		};
		const projected = projectSafeAiTask(unsafeTask);

		expect(projected).toMatchObject({
			id: null,
			status: 'succeeded',
			taskType: 'try_on',
			operation: 'try_on',
			storeId: 4,
			createdFrom: '2026-12-13',
		});
		expect(JSON.stringify(projected)).not.toMatch(
			/private prompt|private wardrobe|private photo|private image reference|not for display/
		);
		expect(projectSafeAiTaskDetail({ task: unsafeTask })).toMatchObject(projected);
		expect(projectSafeAiTaskDetail({ task: 'raw task text' })).toBeNull();
	});

	it('creates list rows without exposing raw objects or undocumented identifiers', () => {
		const rows = projectSafeAiTaskRows(
			[
				{ id: 8, status: 'failed', task_type: 'recognition', raw_result: 'secret result' },
				{ customer_photo_ref: 'private image', status: 'other' },
			],
			2,
			10
		);

		expect(rows).toEqual([
			{
				displayKey: 'page-2-row-1',
				ordinal: 11,
				id: 8,
				status: 'failed',
				taskType: 'recognition',
				operation: null,
				storeId: null,
				storeName: null,
				createdFrom: null,
				createdAt: null,
				outfitId: null,
				isSimulated: null,
				creatorType: null,
				creatorId: null,
				creatorName: null,
				errorCode: null,
				errorMessage: null,
				recordedAttemptCount: 0,
				lastModel: null,
				imageSummary: null,
				inputTokens: null,
				outputTokens: null,
				firstByteMs: null,
				totalMs: null,
				outputTps: null,
				photoRefs: [],
				inputPhotoRefs: [],
				outputPhotoRefs: [],
			},
			{
				displayKey: 'page-2-row-2',
				ordinal: 12,
				id: null,
				status: null,
				taskType: null,
				operation: null,
				storeId: null,
				storeName: null,
				createdFrom: null,
				createdAt: null,
				outfitId: null,
				isSimulated: null,
				creatorType: null,
				creatorId: null,
				creatorName: null,
				errorCode: null,
				errorMessage: null,
				recordedAttemptCount: 0,
				lastModel: null,
				imageSummary: null,
				inputTokens: null,
				outputTokens: null,
				firstByteMs: null,
				totalMs: null,
				outputTps: null,
				photoRefs: [],
				inputPhotoRefs: [],
				outputPhotoRefs: [],
			},
		]);
		expect(JSON.stringify(rows)).not.toMatch(/secret result|private image/);
	});

	it('aggregates real model usage and projects names and images', () => {
		const [row] = projectSafeAiTaskRows([
			{
				id: 7,
				status: 'succeeded',
				task_type: 'try_on',
				operation: 'try_on',
				store_name: '上海旗舰店',
				creator_name: '张三',
				created_by_employee_id: 3,
				input_tokens: 100,
				output_tokens: 50,
				first_byte_ms: 300,
				total_ms: 2000,
				input_photo_refs: ['/input.jpg'],
				output_photo_refs: ['/output.jpg'],
			},
		], 1, 10);

		expect(row).toMatchObject({
			storeName: '上海旗舰店',
			creatorName: '张三',
			creatorType: 'employee',
			inputTokens: 100,
			outputTokens: 50,
			firstByteMs: 300,
			totalMs: 2000,
			outputTps: 25,
			inputPhotoRefs: ['/input.jpg'],
			outputPhotoRefs: ['/output.jpg'],
		});
	});

	it('projects the recognition garment photo from image_summary', () => {
		const [row] = projectSafeAiTaskRows([
			{
				id: 8,
				status: 'succeeded',
				task_type: 'recognition',
				operation: 'recognition',
				image_summary: {
					garment_image_ref: 'garments/recognition.png',
					input_image_url: '/storage/private/garments/recognition.png',
				},
				input: {
					image_ref: 'private/raw-reference-should-not-win',
				},
			},
		], 1, 10);

		expect(row.photoRefs).toEqual(['/storage/private/garments/recognition.png']);
	});

	it('uses one URL per photo when the API supplies both references and URLs', () => {
		const rows = projectSafeAiTaskRows([
			{
				id: 10,
				task_type: 'recognition',
				operation: 'recognition',
				image_summary: {
					garment_image_ref: 'garments/top.jpg',
					input_image_ref: 'garments/top.jpg',
					garment_image_url: '/storage/garments/top.jpg',
					input_image_url: '/storage/garments/top.jpg',
				},
			},
			{
				id: 11,
				task_type: 'recognition',
				operation: 'subject_recognition',
				image_summary: {
					subject_image_ref: 'people/person.jpg',
					subject_image_url: '/storage/people/person.jpg',
				},
			},
			{
				id: 12,
				task_type: 'outfit',
				operation: 'plan',
				image_summary: {
					garment_images: [
						{ garment_image_ref: 'a.jpg', garment_image_url: '/storage/a.jpg' },
						{ garment_image_ref: 'b.jpg', garment_image_url: '/storage/b.jpg' },
					],
				},
			},
			{
				id: 13,
				task_type: 'try_on',
				operation: 'try_on',
				image_summary: {
					subject_image_ref: 'person.jpg',
					subject_image_url: '/storage/person.jpg',
					garment_image_refs: ['a.jpg', 'b.jpg'],
					garment_image_urls: ['/storage/a.jpg', '/storage/b.jpg'],
					output_image_ref: 'result.jpg',
					output_image_url: '/storage/result.jpg',
				},
			},
		], 1, 10);

		expect(rows[0].photoRefs).toEqual(['/storage/garments/top.jpg']);
		expect(rows[1].photoRefs).toEqual(['/storage/people/person.jpg']);
		expect(rows[2].photoRefs).toEqual(['/storage/a.jpg', '/storage/b.jpg']);
		expect(rows[3].inputPhotoRefs).toEqual([]);
		expect(rows[3].outputPhotoRefs).toEqual(['/storage/result.jpg']);
	});

	it('prefers public URLs for expanded task photos', () => {
		const detail = projectSafeAiTaskDetail({
			task: {
				id: 14,
				task_type: 'try_on',
				operation: 'try_on',
				business_detail: {
					subject_image_ref: 'person.jpg',
					subject_image_url: '/storage/person.jpg',
					image_ref: 'result.jpg',
					output_image_url: '/storage/result.jpg',
					appearance_gender: 'female',
				},
			},
		});

		expect(detail?.businessDetail.subjectImage).toBe('/storage/person.jpg');
		expect(detail?.businessDetail.imageRef).toBe('/storage/result.jpg');
		expect(detail?.businessDetail.appearanceGender).toBe('female');
	});

	it('projects only documented subject appearance gender values', () => {
		expect(
			projectSafeAiTaskDetail({
				task: {
					business_detail: { appearance_gender: 'male' },
				},
			})?.businessDetail.appearanceGender
		).toBe('male');
		expect(
			projectSafeAiTaskDetail({
				task: {
					business_detail: { appearance_gender: 'unknown' },
				},
			})?.businessDetail.appearanceGender
		).toBe('unknown');
		expect(
			projectSafeAiTaskDetail({
				task: {
					business_detail: { appearance_gender: 'other' },
				},
			})?.businessDetail.appearanceGender
		).toBeNull();
	});

	it('uses recognition image_summary URL as a safe photo fallback', () => {
		const [row] = projectSafeAiTaskRows([
			{
				id: 9,
				status: 'succeeded',
				task_type: 'recognition',
				operation: 'recognition',
				image_summary: {
					input_image_url: 'http://localhost:8000/storage/kz/13.jpg',
				},
			},
		], 1, 10);

		expect(row.photoRefs).toEqual(['http://localhost:8000/storage/kz/13.jpg']);
	});

	it('projects try-on input and output photos from image_summary', () => {
		const [row] = projectSafeAiTaskRows([
			{
				id: 54,
				status: 'succeeded',
				task_type: 'try_on',
				operation: 'try_on',
				image_summary: {
					subject_image_url: '/storage/person.jpg',
					garment_image_urls: ['/storage/top.jpg', '/storage/pants.jpg'],
					output_image_url: '/storage/result.jpg',
				},
			},
		], 1, 10);

		expect(row.inputPhotoRefs).toEqual([]);
		expect(row.outputPhotoRefs).toEqual(['/storage/result.jpg']);
	});

	it('uses processed model-call attachments instead of source images for visual task inputs', () => {
		const [row] = projectSafeAiTaskRows([
			{
				id: 55,
				status: 'processing',
				task_type: 'try_on',
				operation: 'try_on',
				image_summary: {
					subject_image_url: '/storage/source-person.jpg',
					garment_image_urls: ['/storage/source-garment.jpg'],
					input_photo_refs: ['/storage/processed-composite.jpg'],
				},
				model_calls: [
					{
						operation: 'try_on',
						processed_attachment_status: 'available',
						processed_attachment_urls: ['/storage/processed-composite.jpg'],
						processed_attachment_references: ['ai-diagnostics/composite.jpg'],
					},
				],
			},
		], 1, 10);

		expect(row.inputPhotoRefs).toEqual(['/storage/processed-composite.jpg']);
	});

	it('distinguishes processed visual attachments from source images', () => {
		const composite = getProcessedAttachmentDisplay({
			operation: 'try_on',
			inputMode: 'composite',
			processedImageCount: 1,
			processedAttachmentReferences: ['ai-diagnostics/processed-composite.png'],
			processedAttachmentUrls: ['/storage/processed-composite.png'],
			processedAttachmentStatus: 'available',
		});
		expect(composite).toEqual({
			label: '单图拼接（1 张）',
			references: ['/storage/processed-composite.png'],
		});

		const separate = getProcessedAttachmentDisplay({
			operation: 'mannequin_render',
			inputMode: 'separate',
			processedImageCount: 2,
			processedAttachmentReferences: ['ai-diagnostics/person.png', 'ai-diagnostics/garment.png'],
			processedAttachmentUrls: ['/storage/person.png', '/storage/garment.png'],
			processedAttachmentStatus: 'available',
		});
		expect(separate.label).toBe('多图附件（2 张）');
		expect(separate.references).toEqual(['/storage/person.png', '/storage/garment.png']);

		expect(getProcessedAttachmentDisplay({
			operation: 'try_on',
			inputMode: 'composite',
			processedImageCount: 1,
			processedAttachmentReferences: [],
			processedAttachmentUrls: [],
			processedAttachmentStatus: 'composite_preview_unavailable',
		}).label).toBe('单图拼接（1 张），原发送图未留存');

		expect(getProcessedAttachmentDisplay({
			operation: 'try_on',
			inputMode: 'separate',
			processedImageCount: null,
			processedAttachmentReferences: [],
			processedAttachmentUrls: [],
			processedAttachmentStatus: 'separate_preview_unavailable',
		}).label).toBe('多图附件（数量未知），预览不可用');

		expect(getProcessedAttachmentDisplay({
			operation: 'try_on',
			inputMode: null,
			processedImageCount: null,
			processedAttachmentReferences: [],
			processedAttachmentUrls: [],
			processedAttachmentStatus: null,
		}).label).toBe('未知');
	});

	it('returns only deduplicated request images for model request rendering', () => {
		expect(getAiModelCallRequestImages({
			operation: 'recognition',
			inputMode: null,
			processedImageCount: null,
			processedAttachmentReferences: [],
			processedAttachmentUrls: [],
			processedAttachmentStatus: null,
			imageReferences: ['/storage/garment.jpg', '/storage/garment.jpg'],
		})).toEqual(['/storage/garment.jpg']);

		expect(getAiModelCallRequestImages({
			operation: 'try_on',
			inputMode: 'separate',
			processedImageCount: 2,
			processedAttachmentReferences: [],
			processedAttachmentUrls: ['/storage/person.jpg', '/storage/garment.jpg'],
			processedAttachmentStatus: 'available',
			imageReferences: ['/storage/person.jpg'],
		})).toEqual(['/storage/person.jpg', '/storage/garment.jpg']);

		expect(getAiModelCallRequestImages({
			operation: 'subject_recognition',
			inputMode: null,
			processedImageCount: null,
			processedAttachmentReferences: [],
			processedAttachmentUrls: [],
			processedAttachmentStatus: null,
			imageReferences: [],
		})).toEqual([]);
	});

	it('projects attempt, model call, and business details needed for expanded diagnostics', () => {
		const detail = projectSafeAiTaskDetail({
			task: {
				id: 42,
				status: 'succeeded',
				task_type: 'recognition',
				operation: 'recognition',
				recorded_attempt_count: 1,
				recorded_model_call_count: 2,
				attempts: [
					{
						attempt_number: 1,
						status: 'succeeded',
						provider: 'deepseek',
						model: 'deepseek-flash',
						input_tokens: 20,
						output_tokens: 8,
						cost_amount: '0.125000',
						cost_currency: 'USD',
					},
				],
				model_calls: [
					{
						ai_task_attempt_id: 9,
						step_number: 0,
						operation: 'recognition',
						status: 'succeeded',
						provider: 'deepseek',
						model: 'deepseek-flash',
						final_prompt: '脱敏提示词',
						prompt_length: 42,
						image_references: ['garments/1.jpg'],
						processed_image_count: 1,
						processed_input_bytes: 1024,
						processed_dimensions: [{ width: 512, height: 512 }],
						processed_attachment_references: ['ai-diagnostics/processed.png'],
						processed_attachment_urls: ['/storage/processed.png'],
						processed_attachment_status: 'available',
						proxy_used: false,
						http_status: 200,
						trace_id: 'trace-safe',
						response_result: { attributes: { category: 'tops' } },
						input_tokens: 20,
						output_tokens: 8,
						first_byte_ms: 120,
						total_ms: 900,
					},
					{
						ai_task_attempt_id: 9,
						step_number: 2,
						operation: 'recognition',
						status: 'failed',
						provider: 'openai',
						model: 'gpt-image',
						final_prompt: '重试提示词',
						http_status: 429,
						proxy_used: true,
						error_code: 'provider_error',
					},
				],
				business_detail: {
					attributes: { category: 'tops' },
					garment_image_status: 'referenced',
				},
			},
		});

		expect(detail).not.toBeNull();
		expect(detail?.recordedModelCallCount).toBe(2);
		expect(detail?.modelCalls).toHaveLength(2);
		expect(detail?.modelCalls[0]).toMatchObject({
			attemptId: 9,
			stepNumber: 0,
			promptLength: 42,
			imageReferences: ['garments/1.jpg'],
			processedImageCount: 1,
			processedInputBytes: 1024,
			processedAttachmentReferences: ['ai-diagnostics/processed.png'],
			processedAttachmentUrls: ['/storage/processed.png'],
			processedAttachmentStatus: 'available',
			proxyUsed: false,
			traceId: 'trace-safe',
			firstByteMs: 120,
			totalMs: 900,
		});
		expect(detail?.modelCalls[1]).toMatchObject({
			stepNumber: 2,
			status: 'failed',
			httpStatus: 429,
			proxyUsed: true,
		});
		expect(detail?.businessDetail.attributes).toEqual({ category: 'tops' });
		expect(JSON.stringify(detail)).not.toMatch(/private prompt|private key|person_image_ref/);
	});

	it('shows only config presence and the documented quota enforcement boolean', () => {
		expect(
			projectSafeAiConfig({
				operations: { recognition: { key: 'secret' } },
				quota: { enforced: true, limits: { daily: 10 } },
				api_key: 'secret',
			})
		).toEqual({ operationsPresent: true, quotaEnforced: true });
		expect(projectSafeAiConfig({ quota: { enforced: 'true', limits: { daily: 10 } } })).toEqual({
			operationsPresent: false,
			quotaEnforced: null,
		});
	});

	it('accepts only positive safe integer task IDs', () => {
		expect(isValidAiTaskId(21)).toBe(true);
		expect(isValidAiTaskId(0)).toBe(false);
		expect(isValidAiTaskId(1.2)).toBe(false);
		expect(isValidAiTaskId('21')).toBe(false);
	});
});
