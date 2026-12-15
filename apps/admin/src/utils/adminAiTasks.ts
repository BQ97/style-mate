const taskStatuses = ['pending', 'processing', 'succeeded', 'failed'] as const;
const taskTypes = ['recognition', 'try_on', 'outfit'] as const;
const taskOperations = [
	'recognition',
	'subject_recognition',
	'plan',
	'mannequin_render',
	'try_on',
] as const;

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
	created_to?: string;
}

export interface SafeAiTaskMetadata {
	id: number | null;
	status: AiTaskStatus | null;
	taskType: AiTaskType | null;
	operation: AiTaskOperation | null;
	storeId: number | null;
	storeName: string | null;
	createdFrom: string | null;
	createdAt: string | null;
	outfitId: number | null;
	isSimulated: boolean | null;
	creatorType: 'employee' | 'customer' | null;
	creatorId: number | null;
	creatorName: string | null;
	errorCode: string | null;
	errorMessage: string | null;
}

export interface SafeAiTaskAttempt {
	attemptNumber: number | null;
	status: AiTaskStatus | null;
	provider: string | null;
	model: string | null;
	startedAt: string | null;
	completedAt: string | null;
	durationSeconds: number | null;
	inputTokens: number | null;
	outputTokens: number | null;
	costAmount: number | null;
	costCurrency: string | null;
	errorCode: string | null;
}

export type AiModelCallStatus = 'processing' | 'succeeded' | 'failed' | 'interrupted';

export interface SafeAiModelCall {
	attemptId: number | null;
	stepNumber: number | null;
	invocationId: string | null;
	operation: AiTaskOperation | null;
	status: AiModelCallStatus | null;
	provider: string | null;
	model: string | null;
	finalPrompt: string | null;
	promptLength: number | null;
	imageReferences: string[];
	processedAttachmentReferences: string[];
	processedAttachmentUrls: string[];
	processedAttachmentStatus: string | null;
	processedImageCount: number | null;
	processedInputBytes: number | null;
	processedDimensions: Array<{ width: number; height: number }>;
	inputMode: string | null;
	inferenceParameters: Record<string, unknown> | null;
	proxyUsed: boolean | null;
	sentAt: string | null;
	completedAt: string | null;
	durationMs: number | null;
	httpStatus: number | null;
	traceId: string | null;
	responseResult: Record<string, unknown> | null;
	inputTokens: number | null;
	outputTokens: number | null;
	costAmount: number | null;
	costCurrency: string | null;
	firstByteMs: number | null;
	totalMs: number | null;
	connectMs: number | null;
	tlsMs: number | null;
	errorCode: string | null;
}

export interface SafeAiTaskBusinessDetail {
	attributes: unknown;
	garmentImageStatus: string | null;
	garmentImages: string[];
	pose: unknown;
	framing: unknown;
	background: unknown;
	currentClothing: unknown[];
	appearanceGender: 'male' | 'female' | 'unknown' | null;
	subjectImageStatus: string | null;
	subjectImage: string | null;
	items: unknown[];
	description: string | null;
	imageStatus: string | null;
	imageRef: string | null;
	garmentReferenceCount: number | null;
}

export interface SafeAiTaskDetail extends SafeAiTaskMetadata {
	recordedAttemptCount: number;
	recordedModelCallCount: number;
	attempts: SafeAiTaskAttempt[];
	modelCalls: SafeAiModelCall[];
	businessDetail: SafeAiTaskBusinessDetail;
}

export interface SafeAiTaskRow extends SafeAiTaskMetadata {
	displayKey: string;
	ordinal: number;
	recordedAttemptCount: number;
	lastModel: string | null;
	imageSummary: Record<string, unknown> | null;
	inputTokens: number | null;
	outputTokens: number | null;
	firstByteMs: number | null;
	totalMs: number | null;
	outputTps: number | null;
	photoRefs: string[];
	inputPhotoRefs: string[];
	outputPhotoRefs: string[];
}

export interface SafeAiConfigStatus {
	operationsPresent: boolean;
	quotaEnforced: boolean | null;
}

export interface GarmentAttributeEntry {
	key: string;
	label: string;
	value: string;
}

const garmentAttributeLabels: Record<string, string> = {
	category: '类别',
	subcategory: '子类别',
	color: '主色',
	secondary_color: '辅色',
	pattern: '图案',
	seasons: '季节',
	occasions: '场合',
	brand: '品牌',
	material: '材质',
	fit: '版型',
	sleeve: '袖型',
	length: '长度',
};

function formatGarmentAttributeValue(value: unknown): string {
	if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
		return String(value);
	}
	if (Array.isArray(value)) {
		const values = value.filter(
			(item): item is string | number | boolean =>
				typeof item === 'string' || typeof item === 'number' || typeof item === 'boolean'
		);
		return values.length ? values.map(String).join('、') : '未提供';
	}
	return '未提供';
}

export function getGarmentAttributeEntries(attributes: unknown): GarmentAttributeEntry[] {
	if (!isRecord(attributes)) return [];

	const knownKeys = [
		'category',
		'subcategory',
		'color',
		'secondary_color',
		'pattern',
		'seasons',
		'occasions',
		'brand',
		'material',
		'fit',
		'sleeve',
		'length',
	];
	const labelKeys: Record<string, string> = {
		category: 'category_label',
		subcategory: 'subcategory_label',
		color: 'color_label',
		secondary_color: 'secondary_color_label',
		pattern: 'pattern_label',
		seasons: 'seasons_labels',
		occasions: 'occasions_labels',
	};
	const keys = [
		...knownKeys.filter((key) => key in attributes),
		...Object.keys(attributes).filter(
			(key) =>
				!knownKeys.includes(key) &&
				!key.includes('_label')
		),
	];

	return keys
		.map((key) => {
			const labelKey = labelKeys[key];
			const labelValue = labelKey ? attributes[labelKey] : undefined;
			const value =
				labelValue === undefined
					? formatGarmentAttributeValue(attributes[key])
					: formatGarmentAttributeValue(labelValue);
			return {
				key,
				label: garmentAttributeLabels[key] ?? key,
				value,
			};
		})
		.filter((entry) => entry.value !== '未提供');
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

function dateFilterValue(value: unknown): string | null {
	if (isDateString(value)) {
		return value;
	}
	if (typeof value !== 'number' || !Number.isSafeInteger(value)) {
		return null;
	}

	const date = new Date(value);
	if (Number.isNaN(date.getTime())) {
		return null;
	}

	const year = date.getFullYear();
	const month = String(date.getMonth() + 1).padStart(2, '0');
	const day = String(date.getDate()).padStart(2, '0');
	const formatted = `${String(year).padStart(4, '0')}-${month}-${day}`;
	return isDateString(formatted) ? formatted : null;
}

function enumValue<T extends string>(value: unknown, allowed: readonly T[]): T | null {
	return typeof value === 'string' && allowed.includes(value as T)
		? (value as T)
		: null;
}

function safeNumber(value: unknown, minimum = 0): number | null {
	if (typeof value !== 'number' || !Number.isFinite(value) || value < minimum) {
		return null;
	}
	return value;
}

function safeInteger(value: unknown, minimum = 0): number | null {
	if (typeof value !== 'number' || !Number.isSafeInteger(value) || value < minimum) {
		return null;
	}
	return value;
}

function safeString(value: unknown): string | null {
	return typeof value === 'string' && value.trim() ? value.trim() : null;
}

function safeStringArray(value: unknown): string[] {
	return Array.isArray(value)
		? value.filter((item): item is string => typeof item === 'string' && item.trim().length > 0)
		: [];
}

function preferredImages(urls: unknown, refs: unknown): string[] {
	const preferred = safeStringArray(urls);
	return [...new Set(preferred.length ? preferred : safeStringArray(refs))];
}

export function formatAiTaskCreatedAt(value: string | null): string {
	if (!value) return '未提供';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return '未提供';
	return new Intl.DateTimeFormat('zh-CN', {
		timeZone: 'Asia/Shanghai',
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
		second: '2-digit',
		hour12: false,
	}).format(date).replace(/\//g, '-').replace(/, /g, ' ');
}

export function formatTokenCount(value: number | null): string {
	if (value === null) return '-';
	if (value >= 1000) return `${(value / 1000).toFixed(1)}K`;
	return String(value);
}

export function formatTokenSummary(inputTokens: number | null, outputTokens: number | null) {
	return {
		input: `输入 ${formatTokenCount(inputTokens)}`,
		output: `输出 ${formatTokenCount(outputTokens)}`,
	};
}

export function formatSecondsMs(value: number | null): string {
	return value === null ? '-' : (value / 1000).toFixed(2);
}

export function getAiTaskDurationTone(totalMs: number | null): 'normal' | 'warning' | 'danger' | null {
	if (totalMs === null) return null;
	const seconds = totalMs / 1000;
	if (seconds < 10) return 'normal';
	if (seconds < 20) return 'warning';
	return 'danger';
}

export function formatOutputTps(inputTokens: number | null, totalMs: number | null): string {
	if (inputTokens === null && totalMs === null) return '-';
	if (inputTokens === null || totalMs === null || totalMs <= 0) return '-';
	return (inputTokens / (totalMs / 1000)).toFixed(1);
}

export function formatAiTaskCreatorAndStore(
	creatorName: string | null,
	storeName: string | null
): string {
	return `${creatorName ?? '姓名未提供'} / ${storeName ?? '门店未提供'}`;
}

export interface ProcessedAttachmentDisplay {
	label: string;
	references: string[];
}

export function getProcessedAttachmentDisplay(
	call: Pick<
		SafeAiModelCall,
		| 'operation'
		| 'inputMode'
		| 'processedImageCount'
		| 'processedAttachmentReferences'
		| 'processedAttachmentUrls'
		| 'processedAttachmentStatus'
	>
): ProcessedAttachmentDisplay {
	const isVisualCall =
		call.operation === 'mannequin_render' || call.operation === 'try_on';
	if (!isVisualCall) {
		return { label: '未知', references: [] };
	}

	const references =
		call.processedAttachmentUrls.length
			? call.processedAttachmentUrls
			: call.processedAttachmentReferences;

	if (call.processedAttachmentStatus === 'available' && references.length) {
		const count = call.processedImageCount ?? references.length;
		if (call.inputMode === 'composite') {
			return { label: `单图拼接（${count} 张）`, references: references.slice(0, 1) };
		}
		if (call.inputMode === 'separate') {
			return { label: `多图附件（${count} 张）`, references };
		}
	}

	if (call.inputMode === 'composite') {
		if (call.processedAttachmentStatus === 'composite_preview_unavailable') {
			return { label: '单图拼接（1 张），原发送图未留存', references: [] };
		}
		if (call.processedAttachmentStatus === 'file_missing') {
			return { label: '单图拼接（1 张），预览文件已失效', references: [] };
		}
		return { label: '单图拼接（1 张）', references: [] };
	}

	if (call.inputMode === 'separate') {
		const count = call.processedImageCount;
		const countLabel = count === null ? '数量未知' : `${count} 张`;
		if (call.processedAttachmentStatus === 'separate_preview_unavailable') {
			return { label: `多图附件（${countLabel}），预览不可用`, references: [] };
		}
		if (call.processedAttachmentStatus === 'file_missing') {
			return { label: `多图附件（${countLabel}），预览文件已失效`, references: [] };
		}
		return { label: `多图附件（${countLabel}）`, references: [] };
	}
	return { label: '未知', references: [] };
}

export function getAiModelCallRequestImages(
	call: Pick<
		SafeAiModelCall,
		| 'operation'
		| 'inputMode'
		| 'processedImageCount'
		| 'processedAttachmentReferences'
		| 'processedAttachmentUrls'
		| 'processedAttachmentStatus'
		| 'imageReferences'
	>
): string[] {
	const isVisualCall =
		call.operation === 'mannequin_render' || call.operation === 'try_on';
	if (isVisualCall) {
		return [...new Set(getProcessedAttachmentDisplay(call).references)];
	}

	return [...new Set(call.imageReferences)];
}

export function sanitizeAiTaskFilters(values: Record<string, unknown>): AiTaskFilters {
	const filters: AiTaskFilters = {};
	const storeId = positiveInteger(values.store_id);
	const employeeId = positiveInteger(values.created_by_employee_id);
	const customerId = positiveInteger(values.created_by_customer_id);
	const status = enumValue(values.status, taskStatuses);
	const taskType = enumValue(values.task_type, taskTypes);
	const operation = enumValue(values.operation, taskOperations);
	const createdRange = values.created_range;

	if (storeId !== null) filters.store_id = storeId;
	if (employeeId !== null) filters.created_by_employee_id = employeeId;
	if (customerId !== null) filters.created_by_customer_id = customerId;
	if (status) filters.status = status;
	if (taskType) filters.task_type = taskType;
	if (operation) filters.operation = operation;
	if (Array.isArray(createdRange) && createdRange.length === 2) {
		const [createdFrom, createdTo] = createdRange;
		const startDate = dateFilterValue(createdFrom);
		const endDate = dateFilterValue(createdTo);
		if (startDate && endDate) {
			filters.created_from = startDate;
			filters.created_to = endDate;
		}
	} else if (createdRange === undefined || createdRange === null) {
		if (isDateString(values.created_from)) filters.created_from = values.created_from;
		if (isDateString(values.created_to)) filters.created_to = values.created_to;
	}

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
	const creator = isRecord(record.creator) ? record.creator : null;
	const store = isRecord(record.store) ? record.store : null;
	const creatorType =
		creator?.type === 'employee' || creator?.type === 'customer'
			? creator.type
			: positiveInteger(record.created_by_employee_id) !== null
				? 'employee'
				: positiveInteger(record.created_by_customer_id) !== null
					? 'customer'
					: null;

	return {
		id: positiveInteger(record.id),
		status: enumValue(record.status, taskStatuses),
		taskType: enumValue(record.task_type, taskTypes),
		operation: enumValue(record.operation, taskOperations),
		storeId: positiveInteger(record.store_id),
		storeName:
			safeString(record.store_name) ??
			safeString(store?.name),
		createdFrom: isDateString(record.created_from) ? record.created_from : null,
		createdAt: typeof record.created_at === 'string' ? record.created_at : null,
		outfitId: positiveInteger(record.outfit_id),
		isSimulated: typeof record.is_simulated === 'boolean' ? record.is_simulated : null,
		creatorType,
		creatorId:
			positiveInteger(creator?.id) ??
			(creatorType === 'employee'
				? positiveInteger(record.created_by_employee_id)
				: creatorType === 'customer'
					? positiveInteger(record.created_by_customer_id)
					: null),
		creatorName:
			safeString(record.creator_name) ??
			safeString(record.employee_name) ??
			safeString(record.customer_name) ??
			safeString(creator?.name),
		errorCode: typeof record.error_code === 'string' ? record.error_code : null,
		errorMessage:
			typeof record.error_message === 'string' && record.error_message
				? record.error_message
				: null,
	};
}

export function projectSafeAiTaskDetail(value: unknown): SafeAiTaskDetail | null {
	if (!isRecord(value) || !isRecord(value.task)) {
		return null;
	}

	const task = value.task;
	const rawAttempts = Array.isArray(task.attempts) ? task.attempts : [];
	const attempts = rawAttempts
		.filter(isRecord)
		.map((attempt): SafeAiTaskAttempt => {
			const costAmount =
				typeof attempt.cost_amount === 'number'
					? attempt.cost_amount
					: typeof attempt.cost_amount === 'string' && Number.isFinite(Number(attempt.cost_amount))
						? Number(attempt.cost_amount)
						: null;
			return {
				attemptNumber: positiveInteger(attempt.attempt_number),
				status: enumValue(attempt.status, taskStatuses),
				provider:
					typeof attempt.provider === 'string' && attempt.provider
						? attempt.provider
						: null,
				model:
					typeof attempt.model === 'string' && attempt.model
						? attempt.model
						: null,
				startedAt: typeof attempt.started_at === 'string' ? attempt.started_at : null,
				completedAt:
					typeof attempt.completed_at === 'string' ? attempt.completed_at : null,
				durationSeconds:
					typeof attempt.duration_seconds_approx === 'number' &&
					Number.isFinite(attempt.duration_seconds_approx) &&
					attempt.duration_seconds_approx >= 0
						? attempt.duration_seconds_approx
						: null,
				inputTokens:
					typeof attempt.input_tokens === 'number' &&
					Number.isSafeInteger(attempt.input_tokens) &&
					attempt.input_tokens >= 0
						? attempt.input_tokens
						: null,
				outputTokens:
					typeof attempt.output_tokens === 'number' &&
					Number.isSafeInteger(attempt.output_tokens) &&
					attempt.output_tokens >= 0
						? attempt.output_tokens
						: null,
				costAmount: costAmount !== null && costAmount >= 0 ? costAmount : null,
				costCurrency:
					typeof attempt.cost_currency === 'string' && attempt.cost_currency
						? attempt.cost_currency
						: null,
				errorCode: typeof attempt.error_code === 'string' ? attempt.error_code : null,
			};
		});

	const modelCallStatuses = ['processing', 'succeeded', 'failed', 'interrupted'] as const;
	const rawModelCalls = Array.isArray(task.model_calls) ? task.model_calls : [];
	const modelCalls: SafeAiModelCall[] = rawModelCalls.filter(isRecord).map((call) => {
		const imageReferences = Array.isArray(call.image_references)
			? call.image_references.filter(
					(image): image is string =>
						typeof image === 'string' && image.length > 0
				)
			: [];
		const processedAttachmentReferences = Array.isArray(call.processed_attachment_references)
			? call.processed_attachment_references.filter(
					(image): image is string =>
						typeof image === 'string' && image.length > 0
				)
			: [];
		const processedAttachmentUrls = Array.isArray(call.processed_attachment_urls)
			? call.processed_attachment_urls.filter(
					(image): image is string =>
						typeof image === 'string' && image.length > 0
				)
			: [];
		const processedDimensions = Array.isArray(call.processed_dimensions)
			? call.processed_dimensions
					.filter(isRecord)
					.map((dimension) => ({
						width: safeInteger(dimension.width) ?? 0,
						height: safeInteger(dimension.height) ?? 0,
					}))
					.filter((dimension) => dimension.width > 0 && dimension.height > 0)
			: [];

		return {
			attemptId: positiveInteger(call.ai_task_attempt_id),
			stepNumber: safeInteger(call.step_number),
			invocationId:
				typeof call.invocation_id === 'string' && call.invocation_id
					? call.invocation_id
					: null,
			operation: enumValue(call.operation, taskOperations),
			status: enumValue(call.status, modelCallStatuses),
			provider:
				typeof call.provider === 'string' && call.provider ? call.provider : null,
			model: typeof call.model === 'string' && call.model ? call.model : null,
			finalPrompt:
				typeof call.final_prompt === 'string' && call.final_prompt
					? call.final_prompt
					: null,
			promptLength: safeInteger(call.prompt_length),
			imageReferences,
			processedAttachmentReferences,
			processedAttachmentUrls,
			processedAttachmentStatus:
				typeof call.processed_attachment_status === 'string'
					? call.processed_attachment_status
					: null,
			processedImageCount: safeInteger(call.processed_image_count),
			processedInputBytes: safeInteger(call.processed_input_bytes),
			processedDimensions,
			inputMode:
				typeof call.input_mode === 'string' && call.input_mode ? call.input_mode : null,
			inferenceParameters: isRecord(call.inference_parameters)
				? call.inference_parameters
				: null,
			proxyUsed: typeof call.proxy_used === 'boolean' ? call.proxy_used : null,
			sentAt: typeof call.sent_at === 'string' ? call.sent_at : null,
			completedAt:
				typeof call.completed_at === 'string' ? call.completed_at : null,
			durationMs: safeInteger(call.duration_ms),
			httpStatus: safeInteger(call.http_status),
			traceId: typeof call.trace_id === 'string' && call.trace_id ? call.trace_id : null,
			responseResult: isRecord(call.response_result) ? call.response_result : null,
			inputTokens: safeInteger(call.input_tokens),
			outputTokens: safeInteger(call.output_tokens),
			costAmount: safeNumber(call.cost_amount),
			costCurrency:
				typeof call.cost_currency === 'string' && call.cost_currency
					? call.cost_currency
					: null,
			firstByteMs: safeInteger(call.first_byte_ms),
			totalMs: safeInteger(call.total_ms),
			connectMs: safeInteger(call.connect_ms),
			tlsMs: safeInteger(call.tls_ms),
			errorCode: typeof call.error_code === 'string' ? call.error_code : null,
		};
	});

	const rawBusinessDetail = isRecord(task.business_detail) ? task.business_detail : {};
	const rawGarmentImages =
		rawBusinessDetail.garment_image_url ??
		rawBusinessDetail.garment_images ??
		rawBusinessDetail.garment_image_refs ??
		rawBusinessDetail.garment_image_ref;
	const businessDetail: SafeAiTaskBusinessDetail = {
		attributes: rawBusinessDetail.attributes ?? null,
		garmentImageStatus:
			typeof rawBusinessDetail.garment_image_status === 'string'
				? rawBusinessDetail.garment_image_status
				: null,
		garmentImages:
			typeof rawGarmentImages === 'string'
				? rawGarmentImages.trim()
					? [rawGarmentImages.trim()]
					: []
				: safeStringArray(rawGarmentImages),
		pose: rawBusinessDetail.pose ?? null,
		framing: rawBusinessDetail.framing ?? null,
		background: rawBusinessDetail.background ?? null,
		currentClothing: Array.isArray(rawBusinessDetail.current_clothing)
			? rawBusinessDetail.current_clothing
			: [],
		appearanceGender:
			rawBusinessDetail.appearance_gender === 'male' ||
			rawBusinessDetail.appearance_gender === 'female' ||
			rawBusinessDetail.appearance_gender === 'unknown'
				? rawBusinessDetail.appearance_gender
				: null,
		subjectImageStatus:
			typeof rawBusinessDetail.subject_image_status === 'string'
				? rawBusinessDetail.subject_image_status
				: null,
		subjectImage:
			safeString(rawBusinessDetail.subject_image_url) ??
			safeString(rawBusinessDetail.subject_image) ??
			safeString(rawBusinessDetail.subject_image_ref),
		items: Array.isArray(rawBusinessDetail.items) ? rawBusinessDetail.items : [],
		description:
			typeof rawBusinessDetail.description === 'string'
				? rawBusinessDetail.description
				: null,
		imageStatus:
			typeof rawBusinessDetail.image_status === 'string'
				? rawBusinessDetail.image_status
				: null,
		imageRef:
			safeString(rawBusinessDetail.output_image_url) ??
			safeString(rawBusinessDetail.image_ref),
		garmentReferenceCount: safeInteger(rawBusinessDetail.garment_reference_count),
	};

	return {
		...projectSafeAiTask(task),
		recordedAttemptCount:
			typeof task.recorded_attempt_count === 'number' &&
			Number.isSafeInteger(task.recorded_attempt_count) &&
			task.recorded_attempt_count >= 0
				? task.recorded_attempt_count
				: attempts.length,
		recordedModelCallCount:
			typeof task.recorded_model_call_count === 'number' &&
			Number.isSafeInteger(task.recorded_model_call_count) &&
			task.recorded_model_call_count >= 0
				? task.recorded_model_call_count
				: modelCalls.length,
		attempts,
		modelCalls,
		businessDetail,
	};
}

export function projectSafeAiTaskRows(
	items: unknown[],
	currentPage: number,
	perPage: number
): SafeAiTaskRow[] {
	const safePage = positiveInteger(currentPage) ?? 1;
	const safePerPage = positiveInteger(perPage) ?? 10;

	return items.map((item, index) => {
		const metadata = projectSafeAiTask(item);
		const record = isRecord(item) ? item : {};
		const modelCalls = Array.isArray(record.model_calls)
			? record.model_calls.filter(isRecord)
			: [];
		const inputTokens = safeInteger(record.input_tokens) ??
			modelCalls.reduce<number | null>((sum, call) => {
				const value = safeInteger(call.input_tokens);
				return value === null ? sum : (sum ?? 0) + value;
			}, null);
		const outputTokens = safeInteger(record.output_tokens) ??
			modelCalls.reduce<number | null>((sum, call) => {
				const value = safeInteger(call.output_tokens);
				return value === null ? sum : (sum ?? 0) + value;
			}, null);
		const firstByteMs = safeInteger(record.first_byte_ms) ??
			modelCalls.map((call) => safeInteger(call.first_byte_ms)).find((value) => value !== null) ??
			null;
		const totalMs = safeInteger(record.total_ms) ??
			modelCalls.reduce<number | null>((sum, call) => {
				const value = safeInteger(call.total_ms);
				return value === null ? sum : (sum ?? 0) + value;
			}, null);
		const photoRefs = safeStringArray(record.photo_refs)
			.length
			? safeStringArray(record.photo_refs)
			: safeStringArray(record.image_refs);
		const businessDetail = isRecord(record.business_detail) ? record.business_detail : {};
		const imageSummary = isRecord(record.image_summary) ? record.image_summary : {};
		const rawInput = isRecord(record.input) ? record.input : {};
		const summaryGarmentImages = Array.isArray(imageSummary.garment_images)
			? imageSummary.garment_images
					.filter(isRecord)
					.map((item) =>
						safeString(item.garment_image_url) ?? safeString(item.garment_image_ref)
					)
					.filter((value): value is string => value !== null)
			: preferredImages(imageSummary.garment_image_urls, imageSummary.garment_image_refs);
		const singleGarmentImage =
			safeString(businessDetail.garment_image_url) ??
			safeString(businessDetail.garment_image_ref);
		const resolvedGarmentImages =
			summaryGarmentImages.length
				? [...new Set(summaryGarmentImages)]
				: singleGarmentImage
					? [singleGarmentImage]
					: preferredImages(
						businessDetail.garment_image_urls,
						businessDetail.garment_images ?? businessDetail.garment_image_refs
					);
		const recognitionImage =
			safeString(imageSummary.garment_image_url) ??
			safeString(imageSummary.input_image_url) ??
			safeString(businessDetail.garment_image_url) ??
			safeString(businessDetail.input_image_url) ??
			safeString(imageSummary.garment_image_ref) ??
			safeString(imageSummary.input_image_ref) ??
			safeString(businessDetail.garment_image_ref) ??
			safeString(businessDetail.input_image_ref) ??
			safeString(rawInput.image_ref) ??
			safeString(record.source_image_ref);
		const subjectImage =
			safeString(imageSummary.subject_image_url) ??
			safeString(businessDetail.subject_image_url) ??
			safeString(imageSummary.subject_image_ref) ??
			safeString(businessDetail.subject_image_ref) ??
			safeString(businessDetail.subject_image);
		const resultImage =
			safeString(imageSummary.output_image_url) ??
			safeString(businessDetail.output_image_url) ??
			safeString(imageSummary.output_image_ref) ??
			safeString(record.image_ref) ??
			safeString(businessDetail.image_ref);
		const modelCallInputPhotoRefs = modelCalls.flatMap((call) => {
			if (call.operation !== 'try_on' && call.operation !== 'mannequin_render') return [];
			if (call.processed_attachment_status !== 'available') return [];
			const urls = Array.isArray(call.processed_attachment_urls)
				? call.processed_attachment_urls.filter(
						(value): value is string =>
							typeof value === 'string' && value.length > 0
					)
				: [];
			const references = Array.isArray(call.processed_attachment_references)
				? call.processed_attachment_references.filter(
						(value): value is string =>
							typeof value === 'string' && value.length > 0
					)
				: [];
			return urls.length ? urls : references;
		});
		const inputPhotoRefs =
			safeStringArray(record.input_photo_refs).length
				? [...new Set(safeStringArray(record.input_photo_refs))]
				: safeStringArray(record.input_images).length
					? [...new Set(safeStringArray(record.input_images))]
					: safeStringArray(imageSummary.input_photo_refs).length
						? [...new Set(safeStringArray(imageSummary.input_photo_refs))]
						: [...new Set(modelCallInputPhotoRefs)];
		const outputPhotoRefs =
			safeStringArray(record.output_photo_refs).length
				? safeStringArray(record.output_photo_refs)
				: safeStringArray(record.output_images).length
					? safeStringArray(record.output_images)
					: resultImage
						? [resultImage]
						: [];
		const outputTps =
			outputTokens !== null && totalMs !== null && totalMs > 0
				? Number((outputTokens / (totalMs / 1000)).toFixed(1))
				: null;
		const operationPhotoRefs =
			metadata.taskType === 'outfit'
				? resolvedGarmentImages
				: metadata.operation === 'subject_recognition'
					? subjectImage ? [subjectImage] : []
					: metadata.operation === 'try_on'
						? inputPhotoRefs
						: metadata.operation === 'recognition'
							? recognitionImage
								? [recognitionImage]
								: photoRefs
							: photoRefs.length
								? photoRefs
								: safeStringArray(record.source_image_refs).length
									? safeStringArray(record.source_image_refs)
									: recognitionImage
										? [recognitionImage]
										: [];

		return {
			displayKey: `page-${safePage}-row-${index + 1}`,
			ordinal: (safePage - 1) * safePerPage + index + 1,
			...metadata,
			recordedAttemptCount: 0,
			lastModel: null,
			imageSummary: Object.keys(imageSummary).length ? imageSummary : null,
			inputTokens,
			outputTokens,
			firstByteMs,
			totalMs,
			outputTps,
			photoRefs: operationPhotoRefs,
			inputPhotoRefs,
			outputPhotoRefs,
		};
	});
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
