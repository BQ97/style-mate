import { adminRequest } from './request';

export interface AdminProfile {
	id: number;
	name: string | null;
	nickname: string | null;
	mobile: string | null;
}

interface AdminProfileResponse {
	admin: AdminProfile;
}

export function getAdminProfile(): Promise<AdminProfileResponse> {
	return adminRequest({
		url: 'system/profile',
		method: 'GET',
	});
}

export function updateAdminProfile(
	profile: Pick<AdminProfile, 'name' | 'nickname'>
): Promise<AdminProfileResponse> {
	return adminRequest({
		url: 'system/profile',
		method: 'PATCH',
		data: profile,
	});
}
