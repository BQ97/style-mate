export interface AdminPage<T> {
	data: T[];
	total: number;
	current_page: number;
	per_page: number;
	last_page: number;
}

export class AdminApiError extends Error {
	constructor(
		message: string,
		public readonly ret?: number
	) {
		super(message);
		this.name = 'AdminApiError';
	}
}

function isRecord(value: unknown): value is Record<string, unknown> {
	return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export function unwrapAdminEnvelope<T>(value: unknown): T {
	if (
		!isRecord(value) ||
		typeof value.ret !== 'number' ||
		!('data' in value) ||
		typeof value.msg !== 'string'
	) {
		throw new AdminApiError('后台接口返回格式无效');
	}

	if (value.ret !== 200) {
		throw new AdminApiError(
			typeof value.msg === 'string' && value.msg.trim()
				? value.msg
				: `后台接口业务错误（${value.ret}）`,
			value.ret
		);
	}

	return value.data as T;
}

export function parseAdminPage<T>(value: unknown): AdminPage<T> {
	if (!isRecord(value) || !Array.isArray(value.data)) {
		throw new AdminApiError('后台接口分页数据格式无效');
	}

	const { total, current_page, per_page, last_page } = value;
	if (
		typeof total !== 'number' ||
		!Number.isFinite(total) ||
		total < 0 ||
		typeof current_page !== 'number' ||
		!Number.isInteger(current_page) ||
		current_page < 1 ||
		typeof per_page !== 'number' ||
		!Number.isInteger(per_page) ||
		per_page < 1 ||
		per_page > 100 ||
		typeof last_page !== 'number' ||
		!Number.isInteger(last_page) ||
		last_page < 1
	) {
		throw new AdminApiError('后台接口分页信息无效');
	}

	return {
		data: value.data as T[],
		total,
		current_page,
		per_page,
		last_page,
	};
}
