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
				created_from: '2024-02-29',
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
				created_from: '2023-02-29',
			})
		).toEqual({});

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

		expect(projected).toEqual({
			status: 'succeeded',
			taskType: 'try_on',
			operation: 'try_on',
			storeId: 4,
			createdFrom: '2026-12-13',
		});
		expect(JSON.stringify(projected)).not.toMatch(
			/private prompt|private wardrobe|private photo|private image reference|not for display/
		);
		expect(projectSafeAiTaskDetail({ task: unsafeTask })).toEqual(projected);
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
				status: 'failed',
				taskType: 'recognition',
				operation: null,
				storeId: null,
				createdFrom: null,
			},
			{
				displayKey: 'page-2-row-2',
				ordinal: 12,
				status: null,
				taskType: null,
				operation: null,
				storeId: null,
				createdFrom: null,
			},
		]);
		expect(JSON.stringify(rows)).not.toMatch(/secret result|private image/);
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
