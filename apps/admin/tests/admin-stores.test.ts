import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { createMemoryHistory, createRouter } from 'vue-router';
import employeeRoutes from '../src/router/modules/30-employees';
import { mergeSelectedOptions } from '../src/components/RemoteSelect/options';

const requestMock = vi.fn();
vi.mock('@/utils/http/axios', () => ({ http: { request: requestMock } }));

describe('store management requests', () => {
	beforeEach(() => requestMock.mockReset());

	it('keeps the selected route option visible when it is absent from the first remote page', () => {
		const selectedStore = { id: 8, name: '门店' };
		const options = mergeSelectedOptions(
			[{ id: 9, name: '其他门店' }],
			[{ id: 8, name: '门店' }],
			[8],
			'id'
		);

		expect(options).toEqual([selectedStore, { id: 9, name: '其他门店' }]);
		expect(
			mergeSelectedOptions(
				[{ id: 8, name: '旧名称' }, { id: 9, name: '其他门店' }],
				[selectedStore],
				[8],
				'id'
			)
		).toEqual([selectedStore, { id: 9, name: '其他门店' }]);
		expect(
			mergeSelectedOptions([{ id: 9, name: '其他门店' }], [{ id: 8, name: '门店' }], [], 'id')
		).toEqual([{ id: 9, name: '其他门店' }]);
	});

	it('sends store and manager details for creation and editing and the selected status for disabling', async () => {
		requestMock.mockResolvedValue({ store: { id: 8 } });
		const { createStore, updateStore, updateStoreStatus } =
			await import('../src/api/admin/stores');
		await createStore({
			name: '新门店',
			manager_name: '张店长',
			manager_mobile: '13800138000',
		});
		await updateStore(8, {
			name: '新名称',
			manager_name: '李店长',
			manager_mobile: '13900139000',
		});
		await updateStore(8, { name: '新名称', manager_name: null, manager_mobile: null });
		await updateStoreStatus(8, 'disabled');

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'stores',
				method: 'POST',
				data: {
					name: '新门店',
					manager_name: '张店长',
					manager_mobile: '13800138000',
				},
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{
				url: 'stores/8',
				method: 'PATCH',
				data: {
					name: '新名称',
					manager_name: '李店长',
					manager_mobile: '13900139000',
				},
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			3,
			{
				url: 'stores/8',
				method: 'PATCH',
				data: { name: '新名称', manager_name: null, manager_mobile: null },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			4,
			{ url: 'stores/8/status', method: 'PATCH', data: { status: 'disabled' } },
			{ joinTime: false }
		);
	});

	it('preserves paging and filters when querying store and employee lists', async () => {
		requestMock.mockResolvedValue({
			data: [
				{
					id: 8,
					name: '门店',
					status: 'active',
					manager_employee_id: 5,
					manager: { name: '张店长', mobile: '13800138000' },
					active_members_count: 2,
					created_at: '2026-12-13T04:46:20.000000Z',
				},
			],
			total: 1,
			current_page: 1,
			per_page: 10,
			last_page: 1,
		});
		const { getStorePage } = await import('../src/api/admin/stores');
		const { getEmployeePage } = await import('../src/api/admin/employees');
		const stores = await getStorePage({ current_page: 1, per_page: 10, keyword: '门店' });
		await getEmployeePage({
			current_page: 1,
			per_page: 10,
			keyword: '张',
			store_id: 8,
			status: 'active',
			role: 'employee',
		});
		expect(stores.data[0]?.manager).toEqual({ name: '张店长', mobile: '13800138000' });

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'stores',
				method: 'GET',
				params: { current_page: 1, per_page: 10, keyword: '门店' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{
				url: 'employees',
				method: 'GET',
				params: {
					current_page: 1,
					per_page: 10,
					keyword: '张',
					store_id: 8,
					status: 'active',
					role: 'employee',
				},
			},
			{ joinTime: false }
		);
	});

	it('routes store-filtered navigation to employee management', () => {
		const router = createRouter({ history: createMemoryHistory(), routes: employeeRoutes });
		const resolved = router.resolve({
			name: 'employees_index',
			query: { store_id: '8', store_name: '门店' },
		});
		expect(resolved.path).toBe('/employees/index');
		expect(resolved.query.store_id).toBe('8');
		expect(resolved.query.store_name).toBe('门店');
	});

	it('uses the employee management write and status endpoints', async () => {
		requestMock.mockResolvedValue({ employee: { id: 5 } });
		const {
			createEmployee,
			updateEmployee,
			updateEmployeeMembership,
			updateEmployeeStatus,
		} = await import('../src/api/admin/employees');

		await createEmployee({ mobile: '13800138000', name: '张员工', nickname: '小张' });
		await updateEmployee(5, { name: '张员工', nickname: '小张', role: 'employee' });
		await updateEmployeeMembership(5, { store_id: 8, name: '张员工' });
		await updateEmployeeStatus(5, 'disabled');

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'employees',
				method: 'POST',
				data: { mobile: '13800138000', name: '张员工', nickname: '小张' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{
				url: 'employees/5',
				method: 'PATCH',
				data: { name: '张员工', nickname: '小张', role: 'employee' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			3,
			{
				url: 'employees/5/membership',
				method: 'PUT',
				data: { store_id: 8, name: '张员工' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			4,
			{ url: 'employees/5/status', method: 'PATCH', data: { status: 'disabled' } },
			{ joinTime: false }
		);
	});

	it('uses customer paging, detail, edit and status endpoints', async () => {
		requestMock.mockResolvedValue({
			data: [
				{
					id: 9,
					name: '李客户',
					nickname: '小李',
					status: 'active',
					created_at: '2026-12-13T04:46:20.000000Z',
				},
			],
			total: 1,
			current_page: 1,
			per_page: 10,
			last_page: 1,
		});
		const {
			getCustomerPage,
			getCustomer,
			updateCustomer,
			updateCustomerStatus,
		} = await import('../src/api/admin/customers');

		await getCustomerPage({ current_page: 1, per_page: 10, keyword: '李', status: 'active' });
		requestMock.mockResolvedValueOnce({
			customer: { id: 9, name: '李客户', nickname: '小李', status: 'active' },
			claim_summary: { total: 0 },
		});
		await getCustomer(9);
		await updateCustomer(9, { name: '李客户', nickname: '小李' });
		await updateCustomerStatus(9, 'disabled');

		expect(requestMock).toHaveBeenNthCalledWith(
			1,
			{
				url: 'customers',
				method: 'GET',
				params: { current_page: 1, per_page: 10, keyword: '李', status: 'active' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			2,
			{ url: 'customers/9', method: 'GET' },
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			3,
			{
				url: 'customers/9',
				method: 'PATCH',
				data: { name: '李客户', nickname: '小李' },
			},
			{ joinTime: false }
		);
		expect(requestMock).toHaveBeenNthCalledWith(
			4,
			{ url: 'customers/9/status', method: 'PATCH', data: { status: 'disabled' } },
			{ joinTime: false }
		);
	});
});
