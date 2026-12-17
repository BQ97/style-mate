<template>
	<n-drawer
		v-model:show="replaceModal.show"
		:default-width="550"
		placement="right"
		:show-mask="true"
		:mask-closable="true"
		resizable
	>
		<n-drawer-content title="查找/替换" closable>
			<pre v-html="replaceModal.form.content"></pre>
			<template #footer>
				<n-space justify="end">
					<n-input-group>
						<n-input
							placeholder="请输入查找内容"
							v-model:value="replaceModal.form.find"
							@blur="onClickFind"
							@keydown.enter="onClickFind"
						></n-input>
						<n-button type="info" @click="onClickFind">查找</n-button>
						<n-input
							placeholder="请输入替换内容"
							v-model:value="replaceModal.form.replace"
							@keydown.enter="onClickReplace"
						></n-input>
						<n-button type="warning" @click="onClickReplace">替换</n-button>
					</n-input-group>
					<n-space>
						<n-button @click="onClickResetReplace">重置</n-button>
						<n-button type="success" @click="onClickApplyReplace">应用</n-button>
					</n-space>
				</n-space>
			</template>
		</n-drawer-content>
	</n-drawer>
</template>

<script setup lang="ts">
const props = withDefaults(defineProps<{ value: string }>(), {
	value: '',
});

const emit = defineEmits(['update:value']);

const replaceModal = ref({
	show: false,
	form: {
		content: '',
		find: '',
		replace: '',
	},
});

function showDrawer() {
	replaceModal.value.show = true;
	replaceModal.value.form.content = props.value;
}

function html2Text(html: string) {
	const div = document.createElement('div');
	div.innerHTML = html;
	return div.textContent;
}

function onClickFind() {
	const content = html2Text(replaceModal.value.form.content);
	if (!content) {
		return window.$message.error('内容为空');
	}
	replaceModal.value.form.content = content.replaceAll(replaceModal.value.form.find, (text) => {
		return `<span class="bg-yellow-300">${text}</span>`;
	});
}

function onClickReplace() {
	replaceModal.value.form.content = replaceModal.value.form.content.replaceAll(
		replaceModal.value.form.find,
		replaceModal.value.form.replace
	);
}

function onClickResetReplace() {
	replaceModal.value.form.find = '';
	replaceModal.value.form.replace = '';
	replaceModal.value.form.content = props.value;
}

function onClickApplyReplace() {
	const content = html2Text(replaceModal.value.form.content);
	if (!content) {
		return window.$message.error('内容为空');
	}
	emit('update:value', content);
	replaceModal.value.show = false;
}

defineExpose({
	showDrawer,
});
</script>
