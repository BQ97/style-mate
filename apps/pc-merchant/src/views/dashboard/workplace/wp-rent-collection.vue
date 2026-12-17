<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">租金收缴情况</div>
		</template>

		<n-grid :cols="24" :x-gap="24" class="mt-2 mb-4">
			<n-grid-item :span="8">
				<div class="text-xs text-slate-500">本月应收</div>
				<div class="mt-1 text-2xl font-bold leading-tight text-slate-950">
					¥ {{ thisMonthShouldCollect.toLocaleString() }}
				</div>
			</n-grid-item>
			<n-grid-item :span="8">
				<div class="text-xs text-slate-500">本月已收</div>
				<div class="mt-1 text-2xl font-bold leading-tight text-green-600">
					¥ {{ thisMonthCollected.toLocaleString() }}
				</div>
			</n-grid-item>
			<n-grid-item :span="8">
				<div class="text-xs text-slate-500">收缴率</div>
				<div class="mt-1 text-2xl font-bold leading-tight text-slate-950">
					{{ collectRate }}%
				</div>
			</n-grid-item>
		</n-grid>

		<n-progress
			class="my-[70px]"
			type="line"
			:percentage="collectRate"
			:height="14"
			:show-indicator="true"
			indicator-placement="inside"
			processing
		/>

		<div class="mt-4 flex justify-between gap-3 text-xs text-slate-500">
			<div>
				上月收缴率
				<span class="ml-1 font-semibold text-slate-700">{{ previousRate }}%</span>
			</div>
			<div>
				同比
				<span
					class="ml-1 font-semibold"
					:class="growth > 0 ? 'text-green-600' : 'text-red-600'"
				>
					{{ growth > 0 ? '+' : '' }}{{ growth }}%
				</span>
			</div>
		</div>
	</n-card>
</template>
<script setup lang="ts">
const thisMonthShouldCollect = 286000;
const thisMonthCollected = 156800;
const collectRate = Number(((thisMonthCollected / thisMonthShouldCollect) * 100).toFixed(2));

const previousRate = 48.21;
const growth = Number((collectRate - previousRate).toFixed(2));
</script>
