import { NAvatar, NTag, NText } from 'naive-ui';
import { getImgUrl } from '@/utils/index';
export default {
	table: {
		apiSetting: {
			// 当前页的字段名
			pageField: 'current_page',
			// 每页数量字段名
			sizeField: 'per_page',
			// 接口返回的数据字段名
			listField: 'data',
			// 接口返回总页数字段名
			totalField: 'last_page',
			// 接口返回总条数字段名
			countField: 'total',
		},
		//默认分页数量
		defaultPageSize: 10,
		//可切换每页数量集合
		pageSizes: [10, 20, 30, 40, 50, 100],
	},
	upload: {
		//考虑接口规范不同
		apiSetting: {
			// 集合字段名
			infoField: 'data',
			// 图片地址字段名
			imgField: 'url',
		},
		//最大上传图片大小
		maxSize: 2,
		//图片上传类型
		fileType: [
			'image/png',
			'image/jpg',
			'image/jpeg',
			'image/gif',
			'image/svg+xml',
			'application/pdf',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'application/vnd.ms-excel',
			'application/msword',
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'video/mp4',
			'video/x-msvideo',
			'video/x-matroska',
			'audio/mp3',
			'audio/wav',
			'audio/mpeg',
			'text/csv',
		],
	},
	select: {
		selectPeople: {
			renderSingleSelectTag(item: { avatar?: string; name: string }) {
				const renderAvatar = () => {
					if (item.avatar) {
						return h(NAvatar, {
							src: getImgUrl(item.avatar),
							round: true,
							size: 24,
							style: {
								marginRight: '12px',
							},
						});
					}
					return undefined;
				};

				return h(
					'div',
					{
						style: {
							display: 'flex',
							alignItems: 'center',
						},
					},
					[renderAvatar(), item.name]
				);
			},
			renderMultipleSelectTag(item: {
				avatar?: string;
				name: string;
				handleClose?: Function;
			}) {
				const renderAvatar = () => {
					if (item.avatar) {
						return h(NAvatar, {
							src: getImgUrl(item.avatar),
							round: true,
							size: 24,
							style: {
								marginRight: '12px',
							},
						});
					}
					return undefined;
				};
				return h(
					NTag,
					{
						style: {
							padding: '0 6px 0 4px',
						},
						round: true,
						closable: true,
						onClose: (e) => {
							e.stopPropagation();
							if (item.handleClose) {
								item.handleClose();
							}
						},
					},
					{
						default: () =>
							h(
								'div',
								{
									style: {
										display: 'flex',
										alignItems: 'center',
									},
								},
								[renderAvatar(), item.name]
							),
					}
				);
			},
			renderLabel(item: { avatar?: string; name: string; desc: string }) {
				const renderAvatar = () => {
					if (item.avatar) {
						return h(NAvatar, {
							src: getImgUrl(item.avatar),
							round: true,
							size: 'small',
						});
					}
					return undefined;
				};
				return h(
					'div',
					{
						style: {
							display: 'flex',
							alignItems: 'center',
						},
					},
					[
						renderAvatar(),
						h(
							'div',
							{
								style: {
									marginLeft: '12px',
									padding: '4px 0',
								},
							},
							[
								h('div', item.name),
								h(
									NText,
									{ depth: 3, tag: 'div' },
									{
										default: () => item.desc,
									}
								),
							]
						),
					]
				);
			},
		},
	},
};
