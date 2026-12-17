<template>
	<n-grid cols="1 s:2 m:3 l:5" responsive="screen" :x-gap="12" :y-gap="12">
		<n-grid-item v-for="item in stats" :key="item.title">
			<n-card :bordered="false" class="h-full">
				<div class="flex items-center gap-3">
					<div
						class="inline-flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full"
						:style="{ background: item.iconBg }"
					>
						<n-icon :size="24" :color="item.iconColor">
							<component :is="item.icon" />
						</n-icon>
					</div>
					<div class="flex-1 min-w-0">
						<div class="text-sm text-slate-500">{{ item.title }}</div>
						<div
							class="mt-1 text-3xl font-bold leading-none text-slate-950"
							style="word-break: break-all"
						>
							{{ item.value }}
							<span v-if="item.unit" class="ml-1 text-xs font-medium text-slate-400">
								{{ item.unit }}
							</span>
						</div>
						<div class="mt-2 flex items-center gap-1 text-xs text-slate-500">
							<span>{{ item.changeText }}</span>
							<n-icon :size="14" :color="item.up ? '#16a34a' : '#ef4444'">
								<component :is="item.up ? ArrowUp : ArrowDown" />
							</n-icon>
							<span
								:class="item.up ? 'text-green-600' : 'text-red-600'"
								class="font-medium"
							>
								{{ item.change }}
							</span>
						</div>
					</div>
				</div>
				<div
					:ref="
						(el) => {
							if (el) chartRefs[item.chartKey] = el as HTMLElement;
						}
					"
					class="mt-2.5 h-8 w-full"
				></div>
			</n-card>
		</n-grid-item>
	</n-grid>
</template>
<script lang="ts" setup>
import type { EChartsOption } from 'echarts';

import { formatCNY } from '@/utils';
import { useECharts } from '@/hooks/useECharts';
import {
	WalletOutline,
	ArrowUp,
	ArrowDown,
	HomeOutline,
	DocumentTextOutline,
	CashOutline,
	ClipboardOutline,
} from '@vicons/ionicons5';

interface StatItem {
	title: string;
	value: string;
	unit: string;
	change: number;
	changeText: string;
	up: boolean;
	icon: Component;
	iconColor: string;
	iconBg: string;
	lineColor: string;
	trendData: number[];
	chartKey: string;
}

const stats: StatItem[] = [
	{
		title: '在管房源',
		value: '128',
		unit: '套',
		change: 8,
		changeText: '较昨日',
		up: true,
		icon: HomeOutline,
		iconColor: '#3b82f6',
		iconBg: '#dbeafe',
		lineColor: '#3b82f6',
		trendData: [20, 32, 28, 35, 42, 38, 45],
		chartKey: 'stat-chart-0',
	},
	{
		title: '在管合同',
		value: '96',
		unit: '份',
		change: 6,
		changeText: '较昨日',
		up: true,
		icon: DocumentTextOutline,
		iconColor: '#10b981',
		iconBg: '#d1fae5',
		lineColor: '#10b981',
		trendData: [18, 25, 20, 28, 32, 26, 34],
		chartKey: 'stat-chart-1',
	},
	{
		title: '在租房源',
		value: '112',
		unit: '套',
		change: 7,
		changeText: '较昨日',
		up: false,
		icon: WalletOutline,
		iconColor: '#8b5cf6',
		iconBg: '#ede9fe',
		lineColor: '#8b5cf6',
		trendData: [32, 28, 35, 30, 28, 32, 25],
		chartKey: 'stat-chart-2',
	},
	{
		title: '待收租金额',
		value: formatCNY(256800),
		unit: '',
		change: 3200,
		changeText: '较昨日',
		up: true,
		icon: CashOutline,
		iconColor: '#f59e0b',
		iconBg: '#fef3c7',
		lineColor: '#f59e0b',
		trendData: [42, 38, 48, 52, 48, 56, 62],
		chartKey: 'stat-chart-3',
	},
	{
		title: '待处理事项',
		value: '11',
		unit: '条',
		change: 2,
		changeText: '较昨日',
		up: false,
		icon: ClipboardOutline,
		iconColor: '#ef4444',
		iconBg: '#fee2e2',
		lineColor: '#ef4444',
		trendData: [8, 10, 9, 12, 11, 9, 10],
		chartKey: 'stat-chart-4',
	},
];

const chartRefs = ref<Record<string, HTMLElement | null>>({});
const charts = ref<Record<string, ReturnType<typeof useECharts> | null>>({});

function initChart(element: HTMLElement, item: StatItem) {
	if (!element) return;

	const chart = useECharts(element);

	const option: EChartsOption = {
		grid: { left: 0, right: 0, top: 0, bottom: 0 },
		xAxis: { type: 'category', boundaryGap: false, show: false },
		yAxis: { type: 'value', show: false },
		series: [
			{
				type: 'line',
				data: item.trendData,
				smooth: true,
				symbol: 'none',
				lineStyle: { width: 2, color: item.lineColor },
				areaStyle: {
					color: {
						type: 'linear',
						x: 0,
						y: 0,
						x2: 0,
						y2: 1,
						colorStops: [
							{ offset: 0, color: `${item.lineColor}33` },
							{ offset: 1, color: `${item.lineColor}00` },
						],
					},
				},
			},
		],
	};

	chart.setOptions(option);
	charts.value[item.chartKey] = chart;
}

onMounted(() => {
	stats.forEach((item) => {
		const el = chartRefs.value[item.chartKey];
		if (el) {
			initChart(el, item);
		}
	});
});
</script>
