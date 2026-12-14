<script setup lang="ts">
import { shallowRef } from 'vue';
import { useRouter } from 'vue-router';

type RangeKey = 'today' | '7d' | '30d' | 'custom';

interface Metric {
	label: string;
	value: string;
	note: string;
	accent?: 'blue' | 'amber' | 'green' | 'red';
}

interface OperationMetric {
	name: string;
	route: string;
	query: string;
	waiting: string;
	processing: string;
	succeeded: string;
	failed: string;
	failureRate: string;
	averageTime: string;
	timeoutCount: string;
}

const router = useRouter();
const selectedRange = shallowRef<RangeKey>('30d');
const customRange = shallowRef<[number, number] | null>(null);
const storeId = shallowRef('');
const source = shallowRef<'all' | 'employee' | 'customer'>('all');

const rangeOptions = [
	{ label: '今日', value: 'today' },
	{ label: '7 天', value: '7d' },
	{ label: '30 天', value: '30d' },
	{ label: '自定义', value: 'custom' },
];

const storeOptions = [
	{ label: '全部门店', value: '' },
];

const sourceOptions = [
	{ label: '全部来源', value: 'all' },
	{ label: '员工端', value: 'employee' },
	{ label: '客户端', value: 'customer' },
];

const topMetrics: Metric[] = [
	{ label: '门店总数', value: '—', note: '当前 / 已启用', accent: 'blue' },
	{ label: '员工总数', value: '—', note: '当前 / 已启用', accent: 'blue' },
	{ label: '客户总数', value: '—', note: '当前 / 已启用', accent: 'blue' },
	{ label: '有效订阅门店', value: '—', note: '当前', accent: 'green' },
	{ label: '今日 AI 任务', value: '—', note: '今日创建', accent: 'amber' },
	{ label: '待处理任务', value: '—', note: '等待中', accent: 'amber' },
	{ label: '处理中任务', value: '—', note: '正在执行', accent: 'blue' },
	{ label: '失败任务', value: '—', note: '最新状态为失败', accent: 'red' },
];

const coreSections: Array<{
	title: string;
	description: string;
	route: string;
	metrics: Metric[];
}> = [
	{
		title: '衣物识别与数字衣橱',
		description: '识别任务、确认入橱与有效衣物存量',
		route: '/ai-operations/recognition',
		metrics: [
			{ label: '识别任务', value: '—', note: '期间' },
			{ label: '成功率', value: '—', note: '成功 / 已完成任务' },
			{ label: '新增衣物', value: '—', note: '确认创建 / 手工录入' },
			{ label: '待补图衣物', value: '—', note: '当前' },
		],
	},
	{
		title: 'AI 穿搭与假人图',
		description: '方案任务与假人图任务独立统计',
		route: '/ai-operations/outfit',
		metrics: [
			{ label: '方案任务', value: '—', note: '期间 / 成功率 —' },
			{ label: '已保存方案', value: '—', note: '期间' },
			{ label: '假人图任务', value: '—', note: '期间 / 成功率 —' },
			{ label: '有效假人图方案', value: '—', note: '当前 / 待补图 —' },
		],
	},
	{
		title: '虚拟试穿',
		description: '主体分析与试穿提交分开核算',
		route: '/ai-operations/try-on',
		metrics: [
			{ label: '主体分析', value: '—', note: '期间 / 成功率 —' },
			{ label: '试穿任务', value: '—', note: '期间 / 成功率 —' },
			{ label: '成功试穿图', value: '—', note: '期间' },
			{ label: '失败任务', value: '—', note: '主体分析 / 试穿分别统计' },
		],
	},
];

const operations: OperationMetric[] = [
	{
		name: '衣物识别',
		route: '/ai-operations/recognition',
		query: 'recognition',
		waiting: '—',
		processing: '—',
		succeeded: '—',
		failed: '—',
		failureRate: '—',
		averageTime: '—',
		timeoutCount: '—',
	},
	{
		name: '主体分析',
		route: '/ai-operations/try-on',
		query: 'subject_recognition',
		waiting: '—',
		processing: '—',
		succeeded: '—',
		failed: '—',
		failureRate: '—',
		averageTime: '—',
		timeoutCount: '—',
	},
	{
		name: '穿搭方案',
		route: '/ai-operations/outfit',
		query: 'plan',
		waiting: '—',
		processing: '—',
		succeeded: '—',
		failed: '—',
		failureRate: '—',
		averageTime: '—',
		timeoutCount: '—',
	},
	{
		name: '假人展示图',
		route: '/ai-operations/outfit',
		query: 'mannequin_render',
		waiting: '—',
		processing: '—',
		succeeded: '—',
		failed: '—',
		failureRate: '—',
		averageTime: '—',
		timeoutCount: '—',
	},
	{
		name: '虚拟试穿',
		route: '/ai-operations/try-on',
		query: 'try_on',
		waiting: '—',
		processing: '—',
		succeeded: '—',
		failed: '—',
		failureRate: '—',
		averageTime: '—',
		timeoutCount: '—',
	},
];

function openTasks(route: string, operation: string) {
	void router.push({ path: route, query: { operation } });
}
</script>

<template>
	<div class="flex flex-col gap-4">
		<n-card :bordered="false" class="dashboard-header">
			<div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
				<div>
					<div class="text-xs font-medium uppercase tracking-[0.16em] text-slate-400">
						平台运行
					</div>
					<h1 class="mt-1 text-2xl font-semibold text-slate-950">后台工作台</h1>
					<p class="mt-1 text-sm text-slate-500">
						默认最近 30 天 · Asia/Shanghai · 数据更新时间：等待接口
					</p>
				</div>
				<div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[210px_220px_150px]">
					<n-select
						v-model:value="storeId"
						:options="storeOptions"
						placeholder="门店筛选"
					/>
					<n-select
						v-model:value="source"
						:options="sourceOptions"
						placeholder="来源筛选"
					/>
					<n-select
						v-model:value="selectedRange"
						:options="rangeOptions"
						placeholder="统计周期"
					/>
				</div>
			</div>
			<n-date-picker
				v-if="selectedRange === 'custom'"
				v-model:value="customRange"
				type="daterange"
				class="mt-3"
				clearable
			/>
		</n-card>

		<n-alert type="warning" :bordered="false">
			统计聚合接口尚未提供，当前页面为第一版结构预览，不展示虚构数值。
		</n-alert>

		<n-card title="平台总览" :bordered="false">
			<div class="grid grid-cols-2 gap-px overflow-hidden rounded-lg bg-slate-200 md:grid-cols-4">
				<div
					v-for="metric in topMetrics"
					:key="metric.label"
					class="metric-cell bg-white px-4 py-5"
					:class="metric.accent ? `metric-${metric.accent}` : ''"
				>
					<div class="text-sm text-slate-500">{{ metric.label }}</div>
					<div class="mt-2 text-3xl font-semibold tabular-nums text-slate-950">
						{{ metric.value }}
					</div>
					<div class="mt-1 text-xs text-slate-400">{{ metric.note }}</div>
				</div>
			</div>
		</n-card>

		<div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
			<n-card
				v-for="section in coreSections"
				:key="section.title"
				:bordered="false"
				class="core-card"
			>
				<template #header>
					<div>
						<div class="text-base font-semibold text-slate-950">{{ section.title }}</div>
						<div class="mt-1 text-xs text-slate-400">{{ section.description }}</div>
					</div>
				</template>
				<template #header-extra>
					<n-button text type="primary" @click="openTasks(section.route, '')">
						查看任务
					</n-button>
				</template>
				<div class="grid grid-cols-2 gap-3">
					<div
						v-for="metric in section.metrics"
						:key="metric.label"
						class="rounded-md border border-slate-200 px-3 py-3"
					>
						<div class="text-xs text-slate-500">{{ metric.label }}</div>
						<div class="mt-2 text-2xl font-semibold tabular-nums text-slate-950">
							{{ metric.value }}
						</div>
						<div class="mt-1 text-xs leading-5 text-slate-400">{{ metric.note }}</div>
					</div>
				</div>
			</n-card>
		</div>

		<n-card title="AI 任务运行情况" :bordered="false">
			<div class="overflow-x-auto">
				<table class="operation-table w-full border-collapse text-left">
					<thead>
						<tr>
							<th>操作</th>
							<th>等待中</th>
							<th>处理中</th>
							<th>成功</th>
							<th>失败</th>
							<th>失败率</th>
							<th>平均耗时</th>
							<th>超时未完成</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="operation in operations" :key="operation.name">
							<td class="font-medium text-slate-950">{{ operation.name }}</td>
							<td>{{ operation.waiting }}</td>
							<td>{{ operation.processing }}</td>
							<td>{{ operation.succeeded }}</td>
							<td>{{ operation.failed }}</td>
							<td>{{ operation.failureRate }}</td>
							<td>{{ operation.averageTime }}</td>
							<td>{{ operation.timeoutCount }}</td>
							<td>
								<n-button
									size="small"
									text
									type="primary"
									@click="openTasks(operation.route, operation.query)"
								>
									查看
								</n-button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</n-card>
	</div>
</template>

<style scoped>
.dashboard-header {
	border-top: 3px solid #2563eb;
}

.metric-cell {
	position: relative;
}

.metric-cell::before {
	content: '';
	position: absolute;
	left: 0;
	top: 16px;
	bottom: 16px;
	width: 2px;
	background: #cbd5e1;
}

.metric-blue::before {
	background: #2563eb;
}

.metric-amber::before {
	background: #d97706;
}

.metric-green::before {
	background: #059669;
}

.metric-red::before {
	background: #dc2626;
}

.operation-table th,
.operation-table td {
	padding: 12px 10px;
	white-space: nowrap;
	border-bottom: 1px solid #e2e8f0;
}

.operation-table th {
	color: #64748b;
	font-size: 12px;
	font-weight: 600;
	background: #f8fafc;
}

.operation-table tbody tr:last-child td {
	border-bottom: 0;
}

@media (prefers-reduced-motion: reduce) {
	* {
		animation: none !important;
		transition: none !important;
	}
}
</style>
