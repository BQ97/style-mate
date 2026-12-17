<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">待办事项</div>
		</template>
		<template #header-extra>
			<n-button text type="primary" size="small">更多</n-button>
		</template>

		<div class="flex flex-col gap-3 pt-0.5">
			<div v-for="item in todoList" :key="item.id" class="flex items-center gap-2.5">
				<n-icon :size="18" :color="item.color">
					<component :is="item.icon" />
				</n-icon>
				<div class="flex-1 text-sm text-slate-900">{{ item.label }}</div>
				<n-badge :value="item.count" :max="99" />
			</div>
		</div>
	</n-card>
</template>
<script setup lang="ts">
import {
	CalendarNumberOutline,
	DocumentTextOutline,
	AlertCircleOutline,
	ReceiptOutline,
	PersonOutline,
} from '@vicons/ionicons5';

interface TodoItem {
	id: number;
	label: string;
	count: number;
	icon: Component;
	color: string;
}

const todoList: TodoItem[] = [
	{ id: 1, label: '待跟进客源', count: 5, icon: PersonOutline, color: '#ef4444' },
	{ id: 2, label: '待签约合同', count: 3, icon: DocumentTextOutline, color: '#f97316' },
	{ id: 3, label: '待收款账单', count: 6, icon: ReceiptOutline, color: '#22c55e' },
	{ id: 4, label: '即将到期合同', count: 7, icon: CalendarNumberOutline, color: '#f59e0b' },
	{ id: 5, label: '超时跟进合同', count: 2, icon: AlertCircleOutline, color: '#ef4444' },
];
</script>
