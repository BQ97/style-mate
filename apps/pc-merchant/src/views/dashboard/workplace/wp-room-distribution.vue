<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">房源状态分布</div>
		</template>

		<n-grid :cols="12" :x-gap="24">
			<n-grid-item :span="5">
				<div ref="chartRef" class="h-55 w-55 flex-shrink-0 md:w-full"></div>
			</n-grid-item>
			<n-grid-item :span="7" class="flex items-center">
				<n-space vertical align="start" justify="center">
					<div
						v-for="item in percentList"
						:key="item.name"
						class="flex items-center text-xs"
					>
						<div
							class="mr-2 h-2 w-2 rounded-full"
							:style="{ background: item.color }"
						></div>
						<div class="w-12 text-slate-700">{{ item.name }}</div>
						<div class="text-slate-500">{{ item.value }} 套（{{ item.percent }}%）</div>
					</div>
				</n-space>
			</n-grid-item>
		</n-grid>
	</n-card>
</template>
<script setup lang="ts">
import type { EChartsOption } from 'echarts';

import { useECharts, echartsHooksInterface } from '@/hooks/useECharts';

interface RoomDistributionItem {
	name: string;
	value: number;
	color: string;
}

const chartRef = useTemplateRef('chartRef');
const total = 128;

const distributionList: RoomDistributionItem[] = [
	{ name: '在租', value: 112, color: '#3b82f6' },
	{ name: '空置', value: 16, color: '#34d399' },
	{ name: '预定', value: 8, color: '#a78bfa' },
	{ name: '维修中', value: 5, color: '#f59e0b' },
	{ name: '已下架', value: 3, color: '#f87171' },
];

let chart: echartsHooksInterface;

const percentList = computed(() => {
	const sum = distributionList.reduce((acc, item) => acc + item.value, 0);
	return distributionList.map((item) => ({
		...item,
		percent: sum === 0 ? 0 : Number(((item.value / sum) * 100).toFixed(1)),
	}));
});

onMounted(() => {
	if (!chartRef.value) return;
	chart = useECharts(chartRef.value);

	const option: EChartsOption = {
		tooltip: { trigger: 'item' },
		series: [
			{
				type: 'pie',
				radius: ['58%', '82%'],
				center: ['50%', '52%'],
				avoidLabelOverlap: false,
				label: { show: false },
				labelLine: { show: false },
				data: distributionList.map((item) => ({
					name: item.name,
					value: item.value,
					itemStyle: { color: item.color },
				})),
			},
		],
		graphic: [
			{
				type: 'text',
				left: 'center',
				top: '44%',
				style: {
					text: String(total),
					fill: '#0f172a',
					fontWeight: 700,
					fontSize: 26,
				},
			},
			{
				type: 'text',
				left: 'center',
				top: '58%',
				style: {
					text: '总房源',
					fill: '#64748b',
					fontSize: 12,
				},
			},
		],
	};

	chart.setOptions(option);
});
</script>
