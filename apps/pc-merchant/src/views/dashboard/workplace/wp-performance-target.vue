<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">业绩目标</div>
		</template>
		<template #header-extra>
			<n-button text type="primary" size="small">设置目标</n-button>
		</template>

		<n-space align="center" justify="start">
			<n-progress
				type="circle"
				:percentage="completion"
				:stroke-width="10"
				:show-indicator="true"
			/>

			<n-space vertical align="start" justify="center">
				<n-space align="center" justify="start">
					<div class="text-4xl font-bold leading-[1.1] text-blue-600 md:text-2xl">
						¥ {{ currentAmount.toLocaleString() }}
					</div>
					<div class="mt-0.5 text-lg font-semibold text-slate-700 md:text-base">
						/ ¥ {{ monthlyTarget.toLocaleString() }}
					</div>
				</n-space>
				<div class="mt-2 text-xs text-slate-500">目标完成率</div>
			</n-space>
		</n-space>

		<div class="mt-4.5 mb-2.5 text-sm font-semibold text-slate-700">本月业绩排行榜</div>
		<div class="flex flex-col gap-2.5">
			<div
				v-for="item in rankingList"
				:key="item.id"
				class="flex items-center justify-between"
			>
				<div class="flex items-center gap-2">
					<div class="w-4.5 text-xs font-semibold text-slate-400">{{ item.id }}</div>
					<n-avatar round size="small">{{ item.name.slice(0, 1) }}</n-avatar>
					<div class="text-sm text-slate-700">{{ item.name }}</div>
				</div>
				<div class="text-sm font-semibold text-slate-700">
					¥ {{ item.amount.toLocaleString() }}
				</div>
			</div>
		</div>
	</n-card>
</template>
<script setup lang="ts">
interface RankingItem {
	id: number;
	name: string;
	amount: number;
}

const monthlyTarget = 400000;
const currentAmount = 256800;
const completion = Number(((currentAmount / monthlyTarget) * 100).toFixed(0));

const rankingList: RankingItem[] = [
	{ id: 1, name: '郭晓强', amount: 56800 },
	{ id: 2, name: '李女士', amount: 48500 },
	{ id: 3, name: '王先生', amount: 42300 },
];
</script>
