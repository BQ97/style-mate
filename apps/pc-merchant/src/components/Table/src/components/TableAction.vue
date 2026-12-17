<template>
	<div class="tableAction">
		<div class="flex items-center justify-center gap-2">
			<template v-for="(action, _index) in getActions" :key="`${_index}-${action.label}`">
				<n-button v-bind="action">{{ action.label }}</n-button>
			</template>
			<n-dropdown
				v-if="dropDownActions && getDropdownList.length"
				trigger="hover"
				:options="getDropdownList"
				@select="select"
			>
				<slot name="more"></slot>
				<n-button v-bind="getMoreProps" v-if="!$slots.more" icon-placement="right">
					<div class="flex items-center">
						<span>更多</span>
						<n-icon size="14" class="ml-1">
							<DownOutlined />
						</n-icon>
					</div>
				</n-button>
			</n-dropdown>
		</div>
	</div>
</template>

<script lang="ts" setup>
import { ActionItem } from '@/components/Table';
import { usePermission } from '@/hooks/web/usePermission';
import { isBoolean, isFunction } from '@/utils/is';
import { DownOutlined } from '@vicons/antd';
import { ButtonProps, DropdownProps } from 'naive-ui';

const props = withDefaults(
	defineProps<{
		actions: ActionItem[];
		dropDownActions?: ActionItem[];
		style?: 'button' | 'text';
		select?: DropdownProps['onSelect'];
	}>(),
	{
		style: 'button',
		select: () => {},
		dropDownActions: () => [],
	}
);

const { hasPermission } = usePermission();

const actionType =
	props.style === 'button' ? 'default' : props.style === 'text' ? 'primary' : 'default';
const actionText = props.style === 'button' ? undefined : props.style === 'text' ? true : undefined;

const getMoreProps = computed<ButtonProps>(() => {
	return {
		text: actionText,
		type: actionType,
		size: 'small',
	};
});

const getDropdownList = computed(() => {
	return (toRaw(props.dropDownActions) || [])
		.filter((action) => {
			// @ts-ignore
			return hasPermission(action.auth) && isIfShow(action);
		})
		.map((action) => {
			const { popConfirm } = action;
			return {
				size: 'small',
				text: actionText,
				type: actionType,
				...action,
				...popConfirm,
				onConfirm: popConfirm?.confirm,
				onCancel: popConfirm?.cancel,
			};
		}) as Exclude<DropdownProps['options'], undefined>;
});

function isIfShow(action: ActionItem): boolean {
	const ifShow = action.ifShow;

	let isIfShow = true;

	if (isBoolean(ifShow)) {
		isIfShow = ifShow;
	}
	if (isFunction(ifShow)) {
		isIfShow = ifShow(action);
	}
	return isIfShow;
}

const getActions = computed<ActionItem[]>(() => {
	return (toRaw(props.actions) || [])
		.filter((action) => {
			// @ts-ignore
			return hasPermission(action.auth) && isIfShow(action);
		})
		.map((action) => {
			const { popConfirm } = action;
			//需要展示什么风格，自己修改一下参数
			return {
				size: 'small',
				text: actionText,
				type: actionType,
				...action,
				...popConfirm,
				onConfirm: popConfirm?.confirm,
				onCancel: popConfirm?.cancel,
				enable: !!popConfirm,
			};
		});
});
</script>
