import { describe, expect, it } from 'vite-plus/test';
import { AdminApiError, parseAdminPage, unwrapAdminEnvelope } from '../src/utils/adminApi';

describe('admin API response helpers', () => {
	it('unwraps successful ret/data/msg envelopes', () => {
		expect(unwrapAdminEnvelope({ ret: 200, data: { id: 4 }, msg: 'ok' })).toEqual({ id: 4 });
	});

	it('rejects business errors instead of returning their data as success', () => {
		expect(() => unwrapAdminEnvelope({ ret: 403, data: null, msg: '无权访问' })).toThrow(
			AdminApiError
		);
	});

	it('rejects malformed envelopes', () => {
		expect(() => unwrapAdminEnvelope({ data: [] })).toThrow('后台接口返回格式无效');
	});

	it('accepts empty and populated Laravel paginator results', () => {
		expect(
			parseAdminPage({
				data: [],
				total: 0,
				current_page: 1,
				per_page: 10,
				last_page: 1,
			})
		).toEqual({ data: [], total: 0, current_page: 1, per_page: 10, last_page: 1 });
		expect(
			parseAdminPage({
				data: [{ id: 4 }],
				total: 11,
				current_page: 2,
				per_page: 10,
				last_page: 2,
			}).data
		).toEqual([{ id: 4 }]);
	});

	it('rejects invalid pagination metadata', () => {
		expect(() =>
			parseAdminPage({
				data: [],
				total: 1,
				current_page: 1,
				per_page: 101,
				last_page: 1,
			})
		).toThrow('后台接口分页信息无效');
	});
});
