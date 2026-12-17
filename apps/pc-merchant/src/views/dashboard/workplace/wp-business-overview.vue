<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">业务数据概览</div>
		</template>
		<template #header-extra>
			<div class="w-[180px]">
				<n-tabs type="segment" animated size="small" v-model:value="activeRange">
					<n-tab :name="item.key" v-for="item in rangeOptions" :key="item.key">
						{{ item.label }}
					</n-tab>
				</n-tabs>
			</div>
		</template>

		<n-grid :col="24" :x-gap="12" class="mb-4">
			<n-grid-item v-for="item in trendStats" :span="6" :key="item.title">
				<div class="rounded-[10px] border border-slate-200 bg-slate-50 p-2.5">
					<div class="text-xs text-slate-500">{{ item.title }}</div>
					<div class="mt-1 text-2xl font-bold leading-tight text-slate-950">
						{{ item.value }}
						<span class="ml-1 text-xs font-medium text-slate-400">{{ item.unit }}</span>
					</div>
					<div class="mt-1 text-xs" :style="{ color: item.color }">
						较上月 {{ item.change }}%
					</div>
				</div>
			</n-grid-item>
		</n-grid>

		<div ref="chartRef" class="h-56 w-full"></div>
	</n-card>
</template>
<script setup lang="ts">
import type { EChartsOption } from 'echarts';

import { useECharts, echartsHooksInterface } from '@/hooks/useECharts';

interface TrendStatItem {
	title: string;
	value: number;
	unit: string;
	change: number;
	color: string;
}

type RangeKey = 'month' | 'quarter' | 'year';

const activeRange = ref<RangeKey>('month');
const chartRef = useTemplateRef('chartRef');

const trendStats: TrendStatItem[] = [
	{ title: '新增房源', value: 26, unit: '套', change: 18, color: '#3b82f6' },
	{ title: '新增合同', value: 18, unit: '份', change: 12, color: '#8b5cf6' },
	{ title: '新增客源', value: 65, unit: '组', change: 15, color: '#14b8a6' },
	{ title: '新增带看', value: 23, unit: '次', change: 8, color: '#f59e0b' },
];

const xAxisMap: Record<RangeKey, string[]> = {
	month: ['05-01', '05-05', '05-10', '05-15', '05-20', '05-25', '05-31'],
	quarter: ['3月', '4月', '5月', '6月', '7月', '8月'],
	year: ['1月', '3月', '5月', '7月', '9月', '11月'],
};

const seriesMap: Record<RangeKey, number[][]> = {
	month: [
		[20, 52, 48, 40, 35, 52, 50],
		[38, 45, 68, 34, 52, 78, 70],
		[12, 28, 20, 30, 22, 36, 40],
		[10, 16, 14, 20, 18, 22, 25],
	],
	quarter: [
		[26, 34, 52, 49, 56, 64],
		[18, 26, 45, 38, 42, 54],
		[30, 35, 46, 41, 58, 63],
		[14, 18, 20, 28, 26, 31],
	],
	year: [
		[35, 42, 50, 58, 66, 74],
		[30, 36, 44, 51, 62, 70],
		[24, 31, 38, 46, 54, 61],
		[12, 17, 21, 24, 29, 35],
	],
};

let chart: echartsHooksInterface;

const rangeOptions = [
	{ label: '本月', key: 'month' as const },
	{ label: '本季度', key: 'quarter' as const },
	{ label: '本年', key: 'year' as const },
];

function setChartOption() {
	if (!chart) return;
	const xAxisData = xAxisMap[activeRange.value];
	const seriesData = seriesMap[activeRange.value];

	const option: EChartsOption = {
		grid: { left: 10, right: 16, top: 26, bottom: 8, containLabel: true },
		legend: {
			top: 0,
			right: 10,
			itemWidth: 12,
			itemHeight: 8,
			textStyle: { color: '#64748b', fontSize: 12 },
		},
		tooltip: { trigger: 'axis' },
		xAxis: {
			type: 'category',
			boundaryGap: false,
			data: xAxisData,
			axisLine: { lineStyle: { color: '#e2e8f0' } },
			axisLabel: { color: '#94a3b8', fontSize: 12 },
		},
		yAxis: {
			type: 'value',
			axisLine: { show: false },
			splitLine: { lineStyle: { color: '#e2e8f0' } },
			axisLabel: { color: '#94a3b8', fontSize: 12 },
		},
		series: [
			{
				name: '新增房源',
				type: 'line',
				smooth: true,
				symbol: 'none',
				lineStyle: { width: 2, color: '#3b82f6' },
				data: seriesData[0],
			},
			{
				name: '新增合同',
				type: 'line',
				smooth: true,
				symbol: 'none',
				lineStyle: { width: 2, color: '#8b5cf6' },
				data: seriesData[1],
			},
			{
				name: '新增客源',
				type: 'line',
				smooth: true,
				symbol: 'none',
				lineStyle: { width: 2, color: '#14b8a6' },
				data: seriesData[2],
			},
			{
				name: '新增带看',
				type: 'line',
				smooth: true,
				symbol: 'none',
				lineStyle: { width: 2, color: '#f59e0b' },
				data: seriesData[3],
			},
		],
	};

	chart.setOptions(option);
}

onMounted(() => {
	if (!chartRef.value) return;
	chart = useECharts(chartRef.value);
	setChartOption();
});

watch(activeRange, () => {
	setChartOption();
});
</script>
