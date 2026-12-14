<template>
	<n-select
		:multiple="props.multiple"
		:value="props.value"
		:options="config.options"
		:loading="loadState.loading"
		:placeholder="props.placeholder"
		:label-field="props.labelField"
		:value-field="props.valueField"
		remote
		filterable
		@search="doSearch"
		@focus="doSearch()"
		@scroll="onScroll"
		@update:value="onUpdateValue"
		v-bind="renderPeople"
	></n-select>
</template>
<script lang="ts" setup>
import { toValue, watch, type MaybeRefOrGetter } from 'vue';
import componentSetting from '@/settings/componentSetting';
import { mergeSelectedOptions, type RemoteOption } from './options';

const emits = defineEmits<{
	(e: 'update:value', ...args): void;
}>();

const props = withDefaults(
	defineProps<{
		value: Array<string | number> | string | number | null | undefined;
		placeholder?: string;
		multiple?: boolean;
		labelField?: string;
		valueField?: string;
		searchField?: string;
		loadOptionsApi: (params: any) => any;
		initialOptions?: MaybeRefOrGetter<RemoteOption[]>;
		people?: boolean;
		renderPeople?: {
			nameField: string;
			descField: string;
			avatarField?: string;
		};
		autoFillItem?: boolean;
	}>(),
	{
		placeholder: '请选择',
		multiple: false,
		labelField: 'label',
		valueField: 'value',
		searchField: 'title',
		people: false,
		renderPeople: () => ({ nameField: 'label', avatarField: 'avatar', descField: 'desc' }),
		autoFillItem: false,
	}
);

const queryParams = ref({
	[props.searchField]: null as null | string,
});

const { config, loadState, initOptions, onScroll } = useScrollPage({
	requestApi: async (page) => {
		const result = await props.loadOptionsApi({ ...page, ...queryParams.value });
		const selectedValues = Array.isArray(props.value) ? props.value : [props.value];
		if (page.current_page === 1) {
			result.data = mergeSelectedOptions(
				result.data,
				toValue(props.initialOptions ?? []),
				selectedValues,
				props.valueField
			);
		}
		return result;
	},
	loadedCallBack: (data) =>
		data.map((item) => {
			item.label = item[props.labelField];
			item.value = item[props.valueField];
			if (props.people) {
				item.avatar = props.renderPeople.avatarField
					? item[props.renderPeople.avatarField]
					: undefined;
				item.desc = item[props.renderPeople.descField];
				item.name = item[props.renderPeople.nameField];
			}
			return item;
		}),
});

const throttleDoSearch = useThrottleFn((title: string) => {
	queryParams.value[props.searchField] = title;
	initOptions();
}, 500);

function doSearch(title: string = '') {
	if (loadState.value.loading) {
		return false;
	}

	throttleDoSearch(title);
}

watch(
	() => toValue(props.initialOptions ?? []),
	() => initOptions()
);

const renderPeople = computed(() => {
	if (props.people) {
		return {
			renderLabel: componentSetting.select.selectPeople.renderLabel,
			renderTag: ({ option }) =>
				props.multiple
					? componentSetting.select.selectPeople.renderMultipleSelectTag(option)
					: componentSetting.select.selectPeople.renderSingleSelectTag(option),
		};
	}
	return { renderLabel: undefined, renderTag: undefined };
});

function onUpdateValue(...args) {
	emits('update:value', ...args);
}

onMounted(() => {
	doSearch();
});
</script>
