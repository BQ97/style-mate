import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';

const requestMock = vi.fn();

vi.mock('@/utils/http/axios', () => ({
	http: { request: requestMock },
}));

describe('admin API request helpers', () => {
	beforeEach(() => {
		requestMock.mockReset();
	});

	it('keeps documented pagination and filters without adding timestamp parameters', async () => {
		requestMock.mockResolvedValue({
			data: [{ id: 2 }],
			total: 11,
			current_page: 2,
			per_page: 10,
			last_page: 2,
		});
		const { fetchAdminPage } = await import('../src/api/admin/request');
		const params = { current_page: 2, per_page: 10, keyword: 'north' };

		const result = await fetchAdminPage<{ id: number }>('stores', params);

		expect(requestMock).toHaveBeenCalledWith(
			{ url: 'stores', method: 'GET', params },
			{ joinTime: false }
		);
		expect(result).toMatchObject({ data: [{ id: 2 }], total: 11, current_page: 2 });
	});
});
