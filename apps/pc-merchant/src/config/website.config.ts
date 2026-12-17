import loginImage from '@/assets/images/logo.png';

const globSetting = useGlobSetting();

export const websiteConfig = Object.freeze({
	title: globSetting.title,
	logo: loginImage,
	loginImage: loginImage,
	loginDesc: 'Naive Ui Admin中后台前端/设计解决方案',
});
