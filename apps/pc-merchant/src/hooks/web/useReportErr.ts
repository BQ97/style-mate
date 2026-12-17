import axios from 'axios';
import { BrowserCNType } from '@/utils/browser-type';
import { storage } from '@/utils/Storage';
import { CURRENT_USER } from '@/store/mutation-types';

export function useReportErr() {
	const globSetting = useGlobSetting();
	const browser = BrowserCNType();
	const { baseUrl, apiUrl, errMsgNotifyUrl } = globSetting;
	return (content: any) =>
		axios.post(`${baseUrl}${apiUrl}${errMsgNotifyUrl}`, {
			content: { ...content, browser, user: storage.get(CURRENT_USER, {}) },
		});
}
