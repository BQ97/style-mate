<template>
	<div class="border border-gray-300">
		<Toolbar
			class="border-b border-gray-300"
			:editor="editorRef"
			:defaultConfig="toolbarConfig"
			:mode="mode"
		/>
		<Editor
			:style="editorStyle"
			v-model="content"
			:defaultConfig="editorConfig"
			:mode="mode"
			@onCreated="handleCreated"
		/>
	</div>
</template>

<script setup lang="ts">
import { shallowRef, onBeforeUnmount } from 'vue';
import '@wangeditor-next/editor/dist/css/style.css';
import { IDomEditor } from '@wangeditor-next/editor';
import { Editor, Toolbar } from '@wangeditor-next/editor-for-vue';
import { uploadFile } from '@/api/system/upload';
import { getImgUrl } from '@/utils/index';

withDefaults(
	defineProps<{
		editorStyle?: object;
		mode?: 'default' | 'simple';
	}>(),
	{
		editorStyle: () => ({ height: '500px' }),
		mode: 'default',
	}
);

const content = defineModel('content', {
	required: true,
	type: String,
	default: '',
});

// 编辑器实例，必须用 shallowRef
const editorRef = shallowRef<IDomEditor>();

// 工具栏配置
const toolbarConfig = {
	toolbarKeys: [
		'headerSelect', // 标题选择
		'bold', // 加粗
		'italic', // 斜体
		'through', // 删除线
		'underline', // 下划线
		'justifyCenter', // 居中对齐
		'justifyJustify', // 两端对齐
		'justifyLeft', // 左对齐
		'justifyRight', // 右对齐
		'bulletedList', // 无序列表
		'numberedList', // 有序列表
		'color', // 文字颜色
		'insertLink', // 插入链接
		'fontSize', // 字体大小
		'lineHeight', // 行高
		'delIndent', // 缩进
		'indent', // 增进
		'divider', // 分割线
		'insertTable', // 插入表格
		'undo', // 撤销
		'redo', // 重做
		'clearStyle', // 清除格式
		'fullScreen', // 全屏
		'blockquote', // 引用
		'codeBlock', // 代码块
		'uploadImage', // 上传图片
	],
};

// 编辑器配置
const editorConfig = {
	placeholder: '请输入内容...',
	MENU_CONF: {
		uploadImage: {
			customUpload: (file, insertFn) =>
				uploadFile(file)
					.then((url) => getImgUrl(url))
					.then((url) => insertFn(url)),
		},
	},
};

// 组件销毁时，也及时销毁编辑器
onBeforeUnmount(() => {
	editorRef.value?.destroy();
});

function handleCreated(editor: IDomEditor) {
	editorRef.value = editor; // 记录 editor 实例，重要！
}
</script>

<style scoped>
button {
	margin-top: 20px;
	padding: 2px 5px;
	background-color: #57a3ef;
	border: none;
	color: #fff;
	border-radius: 2px;
}
</style>
