<template>
	<n-upload
		v-bind="uploadProps"
		v-model:file-list="state.fileList"
		@before-upload="beforeUpload"
		ref="uploadRef"
		@finish="finish"
		@change="onChange"
		file-list-class="idcard-custom-upload"
	>
		<slot name="default">
			<template v-if="dragger">
				<n-upload-dragger>
					<div style="margin-bottom: 12px">
						<n-icon size="48" :depth="3">
							<ArchiveOutline />
						</n-icon>
					</div>
					<n-text style="font-size: 16px">点击或者拖动文件到该区域来上传</n-text>
					<n-p depth="3" style="margin: 8px 0 0 0">
						请不要上传敏感数据，比如你的银行卡号和密码，信用卡号有效期和安全码
					</n-p>
				</n-upload-dragger>
			</template>
			<template v-else>
				<template v-if="hasMedia">
					{{ btntxt }}
				</template>
				<template v-else>
					<n-button :loading="state.loading">{{ btntxt }}</n-button>
				</template>
			</template>
		</slot>

		<MediaPreview :urls="mediaList" ref="mediaPreviewRef"></MediaPreview>
	</n-upload>
</template>

<script lang="ts" setup>
import { MediaPreview } from '@/components/MediaGroup';
import { ResultEnum } from '@/enums/httpEnum';
import componentSetting from '@/settings/componentSetting';
import { getImgUrl, compressImage, videoCover } from '@/utils/index';
import { uniqueId } from 'lodash';
import { Result as ResultInterface } from '@/utils/http/axios/types';
import { getFileName } from '@/utils/downloadFile';
import { ArchiveOutline } from '@vicons/ionicons5';
import Sortable from 'sortablejs';
import { isImageUrl, isVideoUrl } from '@/utils/is';
import { checkLogin } from '@/api/system/user';
import { PageEnum } from '@/enums/pageEnum';

const videoThumbUrlMap = new Map<string, string>();

const attrs = useAttrs();

const globSetting = useGlobSetting();

const uploadRef = useTemplateRef('uploadRef');

const router = useRouter();

const props = withDefaults(
	defineProps<{
		action?: string;
		fileType?: 'image' | 'file' | 'video' | ['image', 'video'];
		dataType?: 'string' | 'fileinfo';
		btntxt?: string;
		accept?: string;
		maxSize?: number;
		max?: number;
		multiple?: boolean;
		value: string | string[] | UploadFileInfo[];
		width?: number;
		height?: number;
		headers?: Record<string, string>;
		dragger?: boolean;
		sortable?: boolean;
		disabled?: boolean;
	}>(),
	{
		fileType: 'image',
		dataType: 'string',
		btntxt: '上传',
		accept: '.jpg,.png,.jpeg,.docx,.mp4,.avi',
		maxSize: 50,
		max: 9,
		multiple: false,
		value: () => [],
		width: 50,
		height: 50,
		dragger: false,
		sortable: false, //拖拽调整图片顺序
		disabled: false,
	}
);

const emit = defineEmits(['update:value']);

const hasMedia = computed(() => {
	if (props.fileType === 'image') {
		return true;
	}
	if (props.fileType === 'video') {
		return true;
	}

	if (Array.isArray(props.fileType)) {
		return props.fileType.includes('image') && props.fileType.includes('video');
	}

	return false;
});

const userStore = useUserStore();

const mediaPreviewRef = useTemplateRef('mediaPreviewRef');

const uploadProps = computed(() => {
	const { action, headers, accept, max, multiple, width, height, disabled } = props;
	const data = {
		...attrs,
		action: action ? action : globSetting.uploadUrl,
		headers: {
			...headers,
			Authorization: userStore.getToken,
		},
		accept,
		max,
		multiple,
		width,
		height,
		'response-type': 'json',
		disabled,
	};

	if (props.fileType === 'image') {
		data['list-type'] = 'image-card';
		data['accept'] = 'image/*';
	} else if (props.fileType === 'video') {
		data['list-type'] = 'image-card';
		data['accept'] = 'video/*';
		data['on-preview'] = (file: UploadFileInfo) => {
			if (file.url) {
				mediaPreviewRef.value?.openPreview(file.url);
			} else {
				window.$message.error('视频资源不存在！');
			}
		};
		data['should-use-thumbnail-url'] = () => true;
		data['create-thumbnail-url'] = createThumbnailUrl;
	} else if (
		Array.isArray(props.fileType) &&
		props.fileType.includes('image') &&
		props.fileType.includes('video')
	) {
		data['list-type'] = 'image-card';
		data['accept'] = 'video/*,image/*';
		data['on-preview'] = (file: UploadFileInfo) => {
			if (file.url) {
				mediaPreviewRef.value?.openPreview(file.url);
			} else {
				window.$message.error('视频或图片资源不存在！');
			}
		};
		data['should-use-thumbnail-url'] = () => true;
		data['create-thumbnail-url'] = createThumbnailUrl;
	} else {
		data['show-download-button'] = true;
	}

	return data;
});

const state = reactive<{
	fileList: UploadFileInfo[];
	loading: boolean;
}>({
	fileList: [],
	loading: false,
});

const mediaList = computed(() => {
	return state.fileList
		.map((item) => item.url)
		.filter((url): url is string => url !== undefined && url !== null);
});

const originalImgList = computed(() => {
	if (Array.isArray(props.value)) {
		if (props.dataType === 'string') {
			return state.fileList.map((item) => item.fullPath);
		}
		return state.fileList;
	} else {
		if (state.fileList.length) {
			return state.fileList[0].fullPath;
		} else {
			return '';
		}
	}
});

let sortableInstance: Sortable | null = null;

const initSortable = () => {
	if (!props.sortable || props.disabled) {
		return;
	}
	nextTick(() => {
		const uploadListDom: HTMLElement =
			uploadRef.value?.$el?.querySelector('.n-upload-file-list');
		sortableInstance = new Sortable(uploadListDom, {
			filter: '.n-upload-dragger', //不可拖拽的元素（上传图片按钮框）
			onEnd: (evt) => {
				if (
					evt.oldIndex === undefined ||
					evt.oldIndex < 0 ||
					evt.oldIndex > state.fileList.length
				) {
					return;
				}
				if (
					evt.newIndex === undefined ||
					evt.newIndex < 0 ||
					evt.newIndex > state.fileList.length ||
					evt.newIndex === evt.oldIndex
				) {
					return;
				}
				const draggedItem = state.fileList.splice(evt.oldIndex, 1)[0];
				state.fileList.splice(evt.newIndex, 0, draggedItem);

				emit('update:value', originalImgList.value);
			},
		});
	});
};

async function onChange(options: {
	file: UploadFileInfo;
	fileList: Array<UploadFileInfo>;
	event?: Event;
}) {
	await nextTick();
	if (options.fileList.every((item) => ['removed', 'finished'].includes(item.status))) {
		emit('update:value', originalImgList.value);
	}
}

//赋值默认图片显示
watchEffect(() => {
	if (Array.isArray(props.value)) {
		if (props.dataType === 'string') {
			state.fileList = props.value.map((img) => {
				return {
					id: uniqueId('upload-file-'),
					name: getFileName(img),
					status: 'finished',
					url: getImgUrl(img),
					fullPath: img,
				} as UploadFileInfo;
			});
		} else {
			state.fileList = props.value as UploadFileInfo[];
		}
	} else {
		if (props.value) {
			state.fileList = [
				{
					id: uniqueId('upload-file-'),
					name: getFileName(props.value),
					status: 'finished',
					url: getImgUrl(props.value),
					fullPath: props.value,
				},
			];
		} else {
			state.fileList = [];
		}
	}
});

function checkFileType(fileType: string) {
	return componentSetting.upload.fileType.includes(fileType);
}

//上传之前
async function beforeUpload(e: { file: UploadFileInfo; fileList: UploadFileInfo[] }) {
	if (!e.file) {
		return false;
	}
	const { file } = e;
	if (!file.file) {
		return false;
	}

	const fileInfo = props.fileType === 'image' ? await compressImage(file.file) : file.file;

	// 设置最大值，则判断
	if (fileInfo.size / 1024 / 1024 >= props.maxSize) {
		window.$message.error(`上传文件最大值不能超过${props.maxSize}M`);
		return false;
	}

	// 设置类型,则判断
	const fileType = componentSetting.upload.fileType;
	if (props.accept.split(',').length > 0 && !checkFileType(fileInfo.type)) {
		window.$message.error(`只能上传文件类型为${fileType.join(',')}`);
		return false;
	}

	const refreshRes = await refreshToken();
	if (refreshRes) {
		state.loading = true;
	}

	return refreshRes;
}

async function refreshToken() {
	const isLogin = await checkLogin();
	if (isLogin) {
		return true;
	}

	const refresh = await userStore.refreshToken().catch((err) => {
		console.error('刷新token失败', err);
		userStore.showTokenExpireModal(() => {
			router.replace(PageEnum.BASE_LOGIN);
		});
		return false;
	});

	return Boolean(refresh);
}

//上传结束
function finish(options: { event?: ProgressEvent; file: UploadFileInfo }) {
	const target = options.event?.target as XMLHttpRequest;
	const res = target.response as ResultInterface;
	const infoField = componentSetting.upload.apiSetting.infoField;

	state.loading = false;
	//成功
	if (res.ret === ResultEnum.SUCCESS) {
		const imgUrl = getImgUrl(res[infoField].url);
		window.$message.success('上传成功');

		options.file.url = imgUrl;
		options.file.fullPath = res[infoField].url;
		return options.file;
	} else {
		options.file.status = 'error';
		window.$message.error(res.msg || '上传失败');
	}
}

function createThumbnailUrl(_file: File | null, fileInfo: UploadSettledFileInfo) {
	const fullPath = fileInfo.fullPath!;
	if (isImageUrl(fullPath!)) {
		return;
	}

	if (!isVideoUrl(fullPath)) {
		return;
	}

	if (videoThumbUrlMap.has(fullPath)) {
		return videoThumbUrlMap.get(fullPath);
	}
	return new Promise<string>((resolve, reject) => {
		const video = window.document.createElement('video');
		video.src = getImgUrl(fullPath);
		video.autoplay = true;
		videoCover(video)
			.then((result) => {
				if (result != null) {
					const thumbnailUrl = getImgUrl(result);
					videoThumbUrlMap.set(fullPath, thumbnailUrl);
					resolve(thumbnailUrl);
				}
			})
			.catch((err) => reject(err));
	});
}

const imageCardStyle = computed(() => {
	return {
		width: `${props.width}px`,
		height: `${props.height}px`,
	};
});

onMounted(() => {
	if (props.dragger) {
		uploadRef.value!.draggerInsideRef.value = true;
	}
	initSortable();
});

onUnmounted(() => {
	videoThumbUrlMap.clear();
	sortableInstance?.destroy();
	sortableInstance = null;
});
</script>
<style lang="less">
.sortable-ghost {
	background-color: rgba(30, 189, 218, 0.3);
}
.sortable-chosen {
	border: 2px dashed rgba(30, 189, 218, 1) !important;
	transform: scale(1.02);
}
.icon:hover {
	cursor: pointer;
}

.idcard-custom-upload {
	grid-template-columns: repeat(auto-fill, 50px) !important;
	.n-upload-trigger--image-card {
		width: v-bind('imageCardStyle.width') !important;
		height: v-bind('imageCardStyle.height') !important;
	}

	.n-upload-file--image-card-type {
		width: v-bind('imageCardStyle.width') !important;
		height: v-bind('imageCardStyle.height') !important;
	}
}
</style>
