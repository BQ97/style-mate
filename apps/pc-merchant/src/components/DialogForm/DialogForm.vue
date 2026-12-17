<template>
	<n-modal
		v-model:show="modal.show"
		preset="dialog"
		:title="modal.title"
		:style="style"
		:negative-text="modal.negativeText"
		:positive-button-props="{ size: 'medium' }"
		:negative-button-props="{ size: 'medium' }"
		:positive-text="modal.positiveText"
		@positive-click="onSubmitForm"
		@negative-click="onNegative"
	>
		<BasicForm @register="modal.formRegister">
			<template v-for="item in Object.keys($slots)" #[item]="data" :key="item">
				<slot :name="item" v-bind="data"></slot>
			</template>
		</BasicForm>
	</n-modal>
</template>
<script lang="ts" setup>
import { BasicForm, useForm, FormProps, RegisterFn, FormActionType } from '@/components/Form';
import type { DynamicProps } from '/#/utils';

type TDialogFormConfig = Partial<DynamicProps<FormProps>>;

const props = withDefaults(
	defineProps<{
		config?: TDialogFormConfig;
		style?: Recordable;
		extraData?: Recordable;
	}>(),
	{
		style: () => ({ width: '800px' }),
	}
);

const emits = defineEmits(['negative', 'success']);

const modal = ref<{
	show: boolean;
	title: string;
	positiveText: string;
	negativeText: string;
	formRegister?: RegisterFn;
	formActions?: FormActionType;
	submitApi?: Function;
	param?: Recordable;
}>({
	show: false,
	title: '编辑',
	positiveText: '确认',
	negativeText: '取消',
	formRegister: undefined,
	formActions: undefined,
	submitApi: undefined,
	param: undefined,
});

function initForm(formConfig: () => TDialogFormConfig) {
	const [register, actions] = useForm({
		...formConfig(),
		showAdvancedButton: false,
		showActionButtonGroup: false,
		isFull: false,
		layout: 'block',
	});
	modal.value.formRegister = register;
	modal.value.formActions = actions;
}

function openModal({
	submitApi,
	param,
	title = '编辑',
	positiveText = '确认',
	negativeText = '取消',
	formConfig = () => props.config!,
}: {
	submitApi: Function;
	param?: Recordable;
	title?: string;
	positiveText?: string;
	negativeText?: string;
	formConfig?: () => TDialogFormConfig;
}) {
	modal.value.submitApi = submitApi;
	modal.value.title = title;
	modal.value.positiveText = positiveText;
	modal.value.negativeText = negativeText;
	initForm(formConfig);
	modal.value.show = true;
	if (param) {
		nextTick(() => {
			modal.value.formActions?.setFieldsValue(param);
		});
	}
}

async function onSubmitForm() {
	const result = await modal.value.formActions?.submit();
	if (result) {
		const data = await modal.value.submitApi?.({ ...result, ...props.extraData });
		if (data) {
			window.$message.success('操作成功');
			emits('success', data);
			modal.value.formActions?.resetFields();
			closeModal();
			return true;
		}
	}
	return false;
}

function onNegative() {
	emits('negative', {
		close: closeModal,
		reset: modal.value.formActions?.resetFields,
	});
}

function closeModal() {
	modal.value.show = false;
}

defineExpose({
	openModal,
});
</script>
