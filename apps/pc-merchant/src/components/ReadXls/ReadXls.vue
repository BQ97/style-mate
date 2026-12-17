<template>
	<n-button @click="onClickFile" :loading="loading">
		<template #icon>
			<n-icon>
				<UploadOutlined />
			</n-icon>
		</template>
		<template v-if="file">
			{{ file.name }}
		</template>
		<template v-else>选择工作簿</template>
		<input
			type="file"
			name="file"
			ref="fileRef"
			:accept="accept"
			@change="onChangeFile"
			hidden
		/>
	</n-button>
</template>
<script lang="ts" setup>
import { array2Map } from '@/utils';
import { UploadOutlined } from '@vicons/antd';
import { read, utils } from 'xlsx';

const props = defineProps<{
	skipRow?: number | number[] | ((item: any, index: number) => boolean);
	columns?: string[];
	keyName?: string;
}>();

const emit = defineEmits(['success']);

const loading = ref(false);
const file = ref<File>();

const accept = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

const fileRef = useTemplateRef('fileRef');

function onClickFile() {
	fileRef.value!.click();
}

function onChangeFile(e: Event) {
	const files = Array.from((e.target as HTMLInputElement).files!).filter(
		(file) => file.type === accept
	);
	if (!files.length) {
		window.$message.error('请选择工作簿');
		return;
	}

	file.value = files[0];

	loading.value = true;

	file.value
		.arrayBuffer()
		.then((arrayBuffer) => {
			const workbook = read(arrayBuffer, { type: 'buffer' });
			const sheetName = workbook.SheetNames[0];
			const sheet = workbook.Sheets[sheetName];
			const data = utils
				.sheet_to_json<any>(sheet, { header: 'A' })
				.filter((item, index) => {
					if (props.skipRow) {
						if (props.skipRow instanceof Function) {
							return props.skipRow(item, index) === false;
						}
						if (props.skipRow instanceof Array) {
							return props.skipRow.indexOf(index) === -1;
						}
						return index !== props.skipRow;
					}
					return true;
				})
				.map((item) => {
					if (props.columns) {
						return props.columns.reduce(
							(prev, cur) => {
								prev[cur] = item[cur];
								return prev;
							},
							props.keyName ? { [props.keyName]: item[props.keyName] } : {}
						);
					}
					return item;
				});
			emit('success', props.keyName ? array2Map(data, props.keyName) : data);
		})
		.finally(() => {
			loading.value = false;
		});
}
</script>
