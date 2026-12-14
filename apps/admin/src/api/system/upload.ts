import { http } from '@/utils/http/axios';
import { validateAdminUploadFile } from '@/utils/adminUpload';

const globSetting = useGlobSetting();

const globUploadUrl = globSetting.uploadUrl;

export async function uploadFile(file: File, url?: string) {
	const validationError = validateAdminUploadFile(file);
	if (validationError) {
		window.$message.error(validationError);
		throw new Error(validationError);
	}
	const uploadUrl = url ?? globUploadUrl;
	if (!uploadUrl) {
		throw new Error('未配置管理员图片上传地址');
	}

	const result = await http.uploadFile<{ url: string }>(
		{
			url: uploadUrl,
		},
		{
			name: 'file',
			file,
		}
	);

	if (!result || typeof result.url !== 'string' || !result.url) {
		throw new Error('管理员图片上传接口未返回图片地址');
	}

	return result.url;
}
