import { http } from '@/utils/http/axios';
import { CreateAxiosOptions } from '@/utils/http/axios/types';

const globSetting = useGlobSetting();

const globUploadUrl = globSetting.uploadUrl!;

export async function uploadFile(file: File, url: string = globUploadUrl, data: Recordable = {}) {
	const response = await http.uploadFile(
		{
			url,
		},
		{
			name: 'file',
			file,
			data,
		}
	);

	const config: CreateAxiosOptions = response.config;
	if (config.transform?.transformRequestData) {
		const result = config.transform.transformRequestData(response, {
			isShowMessage: true,
			isTransformResponse: true,
		});

		if (result) {
			return Promise.resolve(result.url);
		}
	}

	return Promise.reject(response);
}
