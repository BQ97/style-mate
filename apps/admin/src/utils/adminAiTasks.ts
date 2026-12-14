const taskStatuses = ['pending', 'processing', 'succeeded', 'failed'] as const;
const taskTypes = ['recognition', 'try_on', 'outfit'] as const;
const taskOperations = ['recognition', 'plan', 'mannequin_render', 'try_on'] as const;

export type AiTaskStatus = (typeof taskStatuses)[number];
export type AiTaskType = (typeof taskTypes)[number];
export type AiTaskOperation = (typeof taskOperations)[number];

export interface AiTaskFilters {
	store_id?: number;
	status?: AiTaskStatus;
	task_type?: AiTaskType;
	operation?: AiTaskOperation;
	created_by_employee_id?: number;
	created_by_customer_id?: number;
	created_from?: string;
}

export interface SafeAiTaskMetadata {
	status: AiTaskStatus | null;
	taskType: AiTaskType | null;
	operation: AiTaskOperation | null;
	storeId: number | null;
	createdFrom: string | null;
}

export interface SafeAiTaskRow extends SafeAiTaskMetadata {
	displayKey: string;
	ordinal: number;
}

export interface SafeAiConfigStatus {
	operationsPresent: boolean;
	quotaEnforced: boolean | null;
}

function isRecord(value: unknown): value is Record<string, unknown> {
	return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function positiveInteger(value: unknown): number | null {
	if (typeof value === 'number') {
		return Number.isSafeInteger(value) && value > 0 ? value : null;
	}

	if (typeof value !== 'string' || !/^[1-9]\d*$/.test(value)) {
		return null;
	}

	const parsed = Number(value);
	return Number.isSafeInteger(parsed) ? parsed : null;
}

function isDateString(value: unknown): value is string {
	if (typeof value !== 'string') {
		return false;
	}

	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
	if (!match) {
		return false;
	}

	const year = Number(match[1]);
	const month = Number(match[2]);
	const day = Number(match[3]);
	if (year < 1 || month < 1 || month > 12) {
		return false;
	}

	const leapYear = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
	const daysInMonth = [31, leapYear ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
	return day >= 1 && day <= daysInMonth[month - 1];
}

function enumValue<T extends string>(value: unknown, allowed: readonly T[]): T | null {
	return typeof value === 'string' && allowed.includes(value as T)
		? (value as T)
		: null;
}

export function sanitizeAiTaskFilters(values: Record<string, unknown>): AiTaskFilters {
	const filters: AiTaskFilters = {};
	const storeId = positiveInteger(values.store_id);
	const employeeId = positiveInteger(values.created_by_employee_id);
	const customerId = positiveInteger(values.created_by_customer_id);
	const status = enumValue(values.status, taskStatuses);
	const taskType = enumValue(values.task_type, taskTypes);
	const operation = enumValue(values.operation, taskOperations);

	if (storeId !== null) filters.store_id = storeId;
	if (employeeId !== null) filters.created_by_employee_id = employeeId;
	if (customerId !== null) filters.created_by_customer_id = customerId;
	if (status) filters.status = status;
	if (taskType) filters.task_type = taskType;
	if (operation) filters.operation = operation;
	if (isDateString(values.created_from)) filters.created_from = values.created_from;

	return filters;
}

export function buildAiTaskPageParams(
	page: { current_page?: unknown; per_page?: unknown },
	filters: AiTaskFilters
): Record<string, string | number> {
	const requestedPage = positiveInteger(page.current_page) ?? 1;
	const requestedPerPage = positiveInteger(page.per_page);

	return {
		...filters,
		current_page: requestedPage,
		per_page:
			requestedPerPage !== null && requestedPerPage <= 100 ? requestedPerPage : 10,
	};
}

export function projectSafeAiTask(value: unknown): SafeAiTaskMetadata {
	const record = isRecord(value) ? value : {};

	return {
		status: enumValue(record.status, taskStatuses),
		taskType: enumValue(record.task_type, taskTypes),
		operation: enumValue(record.operation, taskOperations),
		storeId: positiveInteger(record.store_id),
		createdFrom: isDateString(record.created_from) ? record.created_from : null,
	};
}

export function projectSafeAiTaskDetail(value: unknown): SafeAiTaskMetadata | null {
	if (!isRecord(value) || !isRecord(value.task)) {
		return null;
	}

	return projectSafeAiTask(value.task);
}

export function projectSafeAiTaskRows(
	items: unknown[],
	currentPage: number,
	perPage: number
): SafeAiTaskRow[] {
	const safePage = positiveInteger(currentPage) ?? 1;
	const safePerPage = positiveInteger(perPage) ?? 10;

	return items.map((item, index) => ({
		displayKey: `page-${safePage}-row-${index + 1}`,
		ordinal: (safePage - 1) * safePerPage + index + 1,
		...projectSafeAiTask(item),
	}));
}

export function projectSafeAiConfig(value: unknown): SafeAiConfigStatus {
	if (!isRecord(value)) {
		return { operationsPresent: false, quotaEnforced: null };
	}

	const quota = isRecord(value.quota) ? value.quota : null;
	return {
		operationsPresent: Object.hasOwn(value, 'operations'),
		quotaEnforced: typeof quota?.enforced === 'boolean' ? quota.enforced : null,
	};
}

export function isValidAiTaskId(value: unknown): value is number {
	return typeof value === 'number' && positiveInteger(value) !== null;
}
