import { describe, expect, it } from 'vite-plus/test';
import {
	buildAiTaskPageParams,
	isValidAiTaskId,
	projectSafeAiConfig,
	projectSafeAiTask,
	projectSafeAiTaskDetail,
	projectSafeAiTaskRows,
	sanitizeAiTaskFilters,
} from '../src/utils/adminAiTasks';

describe('admin AI task safe projections and filters', () => {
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
				createdFrom: null,
				createdAt: null,
				outfitId: null,
				isSimulated: null,
				creatorType: null,
				creatorId: null,
				errorCode: null,
				errorMessage: null,
				recordedAttemptCount: 0,
				lastModel: null,
			},
			{
				displayKey: 'page-2-row-2',
				ordinal: 12,
				id: null,
				status: null,
				taskType: null,
				operation: null,
				storeId: null,
				createdFrom: null,
				createdAt: null,
				outfitId: null,
				isSimulated: null,
				creatorType: null,
				creatorId: null,
				errorCode: null,
				errorMessage: null,
				recordedAttemptCount: 0,
				lastModel: null,
			},
		]);
		expect(JSON.stringify(rows)).not.toMatch(/secret result|private image/);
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
